<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\ManufacturingBatch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemBatchAllocation;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Support\StorefrontCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manages batch-level warehouse inventory, expiry blocking, manual order batch allocation,
 * cancellation/return batch restoration, and recall traceability.
 */
class InventoryBatchService
{
    /** Returns minimum shelf-life days required before dispatch (0 = block on & after expiry_date <= today). */
    public function minShelfDays(): int
    {
        return max(0, (int) Setting::get('inventory_min_dispatch_shelf_days', 0));
    }

    /**
     * Creates a new multi-product ManufacturingBatch (or appends new SKUs to an existing one)
     * and synchronizes sellable stock for every included product/variant.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrAppendManufacturingBatch(array $data, int $adminId): ManufacturingBatch
    {
        return DB::transaction(function () use ($data, $adminId): ManufacturingBatch {
            $existingMasterId = ! empty($data['existing_batch_id']) ? (int) $data['existing_batch_id'] : null;

            if ($existingMasterId) {
                $master = ManufacturingBatch::query()->whereKey($existingMasterId)->lockForUpdate()->firstOrFail();
            } else {
                $batchNo = Str::upper(trim((string) $data['batch_no']));
                $master = ManufacturingBatch::query()->where('batch_no', $batchNo)->lockForUpdate()->first();

                if ($master) {
                    if (empty($data['append_existing'])) {
                        throw ValidationException::withMessages([
                            'batch_no' => ["Batch '{$batchNo}' already exists. Select 'Add to Existing Batch' to inward additional products into it."],
                        ]);
                    }
                } else {
                    $master = ManufacturingBatch::create([
                        'batch_no' => $batchNo,
                        'mfg_date' => $data['mfg_date'],
                        'default_expiry_date' => $data['default_expiry_date'],
                        'manufacturer_name' => trim((string) $data['manufacturer_name']),
                        'is_active' => (bool) ($data['is_active'] ?? true),
                        'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                        'created_by' => $adminId,
                    ]);
                }
            }

            $touchedSkus = [];
            foreach ($data['items'] ?? [] as $index => $itemData) {
                $batchLine = $this->attachSkuToMasterBatch($master, $itemData, $adminId, (string) $index);
                $touchedSkus[$this->componentKey((int) $batchLine->product_id, $batchLine->product_variant_id ? (int) $batchLine->product_variant_id : null)] = [
                    (int) $batchLine->product_id,
                    $batchLine->product_variant_id ? (int) $batchLine->product_variant_id : null,
                ];
            }

            foreach ($touchedSkus as [$prodId, $varId]) {
                $this->recalculateSellableStock($prodId, $varId);
            }

            return $master->fresh('items');
        });
    }

    /** Creates a single SKU batch lot (backed by a ManufacturingBatch master header). */
    public function createBatch(array $data, int $adminId): InventoryBatch
    {
        $batchNo = Str::upper(trim((string) $data['batch_no']));
        $master = $this->createOrAppendManufacturingBatch([
            'batch_no' => $batchNo,
            'mfg_date' => $data['mfg_date'],
            'default_expiry_date' => $data['expiry_date'],
            'manufacturer_name' => $data['manufacturer_name'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'notes' => $data['notes'] ?? null,
            'append_existing' => true,
            'items' => [[
                'product_id' => $data['product_id'],
                'product_variant_id' => $data['product_variant_id'] ?? null,
                'qty_received' => $data['qty_received'],
                'expiry_date' => $data['expiry_date'],
                'is_active' => (bool) ($data['is_active'] ?? true),
                'notes' => $data['notes'] ?? null,
            ]],
        ], $adminId);

        $productId = (int) $data['product_id'];
        $variantId = isset($data['product_variant_id']) && $data['product_variant_id'] !== ''
            ? (int) $data['product_variant_id']
            : $this->resolveDefaultVariantId($productId);

        return InventoryBatch::query()
            ->where('manufacturing_batch_id', $master->id)
            ->where('product_id', $productId)
            ->when(
                $variantId !== null,
                fn ($q) => $q->where('product_variant_id', $variantId),
                fn ($q) => $q->whereNull('product_variant_id')
            )
            ->firstOrFail();
    }

    /** Updates shared ManufacturingBatch header fields & optional child SKU quantities, keeping allocations intact. */
    public function updateManufacturingBatch(ManufacturingBatch $master, array $data): ManufacturingBatch
    {
        return DB::transaction(function () use ($master, $data): ManufacturingBatch {
            $lockedMaster = ManufacturingBatch::query()->whereKey($master->id)->lockForUpdate()->firstOrFail();

            $newBatchNo = Str::upper(trim((string) $data['batch_no']));
            $duplicateMaster = ManufacturingBatch::query()
                ->where('batch_no', $newBatchNo)
                ->where('id', '!=', $lockedMaster->id)
                ->lockForUpdate()
                ->exists();

            if ($duplicateMaster) {
                throw ValidationException::withMessages([
                    'batch_no' => ["Batch '{$newBatchNo}' already exists."],
                ]);
            }

            $lockedMaster->update([
                'batch_no' => $newBatchNo,
                'mfg_date' => $data['mfg_date'],
                'default_expiry_date' => $data['default_expiry_date'],
                'manufacturer_name' => trim((string) $data['manufacturer_name']),
                'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : $lockedMaster->is_active,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            $touchedSkus = [];
            $childBatches = InventoryBatch::query()
                ->where('manufacturing_batch_id', $lockedMaster->id)
                ->lockForUpdate()
                ->get();

            foreach ($childBatches as $child) {
                $child->update([
                    'batch_no' => $lockedMaster->batch_no,
                    'mfg_date' => $lockedMaster->mfg_date,
                    'manufacturer_name' => $lockedMaster->manufacturer_name,
                ]);
                $touchedSkus[$this->componentKey((int) $child->product_id, $child->product_variant_id ? (int) $child->product_variant_id : null)] = [
                    (int) $child->product_id,
                    $child->product_variant_id ? (int) $child->product_variant_id : null,
                ];
            }

            foreach ($touchedSkus as [$prodId, $varId]) {
                $this->recalculateSellableStock($prodId, $varId);
            }

            return $lockedMaster->fresh('items');
        });
    }

    /** Master batch recall/quarantine toggle: immediately affects every SKU produced in that batch. */
    public function toggleMasterStatus(ManufacturingBatch $master, bool $active): ManufacturingBatch
    {
        return DB::transaction(function () use ($master, $active): ManufacturingBatch {
            $lockedMaster = ManufacturingBatch::query()->whereKey($master->id)->lockForUpdate()->firstOrFail();
            $lockedMaster->update(['is_active' => $active]);

            $children = InventoryBatch::query()
                ->where('manufacturing_batch_id', $lockedMaster->id)
                ->lockForUpdate()
                ->get();

            $touchedSkus = [];
            foreach ($children as $child) {
                $child->update(['is_active' => $active]);
                $touchedSkus[$this->componentKey((int) $child->product_id, $child->product_variant_id ? (int) $child->product_variant_id : null)] = [
                    (int) $child->product_id,
                    $child->product_variant_id ? (int) $child->product_variant_id : null,
                ];
            }

            foreach ($touchedSkus as [$prodId, $varId]) {
                $this->recalculateSellableStock($prodId, $varId);
            }

            return $lockedMaster->fresh('items');
        });
    }

    /** Deletes an entire ManufacturingBatch only if none of its SKU lines were ever allocated to orders. */
    public function deleteManufacturingBatch(ManufacturingBatch $master): void
    {
        DB::transaction(function () use ($master): void {
            $lockedMaster = ManufacturingBatch::query()->whereKey($master->id)->lockForUpdate()->firstOrFail();
            $children = InventoryBatch::query()
                ->where('manufacturing_batch_id', $lockedMaster->id)
                ->lockForUpdate()
                ->get();

            $hasAllocations = $children->contains(
                fn (InventoryBatch $b) => (int) $b->qty_allocated > 0 || $b->allocations()->exists()
            );

            if ($hasAllocations) {
                throw ValidationException::withMessages([
                    'batch' => ["Cannot delete batch '{$lockedMaster->batch_no}' because one or more products in it have order allocation history. Quarantine it instead."],
                ]);
            }

            $touchedSkus = $children->map(fn (InventoryBatch $b) => [
                (int) $b->product_id,
                $b->product_variant_id ? (int) $b->product_variant_id : null,
            ])->all();

            $lockedMaster->delete();

            foreach ($touchedSkus as [$prodId, $varId]) {
                $this->recalculateSellableStock($prodId, $varId);
            }
        });
    }

    /** Attaches one product/variant line item into an existing locked ManufacturingBatch header. */
    private function attachSkuToMasterBatch(
        ManufacturingBatch $master,
        array $itemData,
        int $adminId,
        string $rowIndex
    ): InventoryBatch {
        $productId = (int) $itemData['product_id'];
        $variantId = isset($itemData['product_variant_id']) && $itemData['product_variant_id'] !== ''
            ? (int) $itemData['product_variant_id']
            : $this->resolveDefaultVariantId($productId);

        if ($variantId !== null) {
            ProductVariant::where('product_id', $productId)->findOrFail($variantId);
        }

        $duplicate = InventoryBatch::query()
            ->where('product_id', $productId)
            ->when(
                $variantId !== null,
                fn ($q) => $q->where('product_variant_id', $variantId),
                fn ($q) => $q->whereNull('product_variant_id')
            )
            ->where('batch_no', $master->batch_no)
            ->lockForUpdate()
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                "items.{$rowIndex}.product_variant_id" => ["This product/variant is already listed inside batch '{$master->batch_no}'."],
            ]);
        }

        $qtyReceived = (int) $itemData['qty_received'];
        $expiryDate = ! empty($itemData['expiry_date'])
            ? $itemData['expiry_date']
            : $master->default_expiry_date?->toDateString();

        if ($master->mfg_date && $expiryDate && Carbon::parse($expiryDate)->lte($master->mfg_date)) {
            throw ValidationException::withMessages([
                "items.{$rowIndex}.expiry_date" => ["Expiry Date must be later than Manufacturing Date ({$master->mfg_date->format('d M Y')})."],
            ]);
        }

        $batch = InventoryBatch::create([
            'manufacturing_batch_id' => $master->id,
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'batch_no' => $master->batch_no,
            'mfg_date' => $master->mfg_date?->toDateString(),
            'expiry_date' => $expiryDate,
            'manufacturer_name' => $master->manufacturer_name,
            'qty_received' => $qtyReceived,
            'qty_available' => $qtyReceived,
            'qty_allocated' => 0,
            'is_active' => isset($itemData['is_active']) ? (bool) $itemData['is_active'] : (bool) $master->is_active,
            'notes' => isset($itemData['notes']) && trim((string) $itemData['notes']) !== '' ? trim((string) $itemData['notes']) : null,
            'created_by' => $adminId,
        ]);

        $this->ensureBatchTrackedInventory($productId, $variantId);

        return $batch;
    }

    /** Updates batch provenance and quantities without breaking existing order allocations. */
    public function updateBatch(InventoryBatch $batch, array $data): InventoryBatch
    {
        return DB::transaction(function () use ($batch, $data): InventoryBatch {
            $locked = InventoryBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            $newBatchNo = Str::upper(trim((string) $data['batch_no']));
            $duplicate = InventoryBatch::query()
                ->where('product_id', $locked->product_id)
                ->when(
                    $locked->product_variant_id !== null,
                    fn ($q) => $q->where('product_variant_id', $locked->product_variant_id),
                    fn ($q) => $q->whereNull('product_variant_id')
                )
                ->where('batch_no', $newBatchNo)
                ->where('id', '!=', $locked->id)
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'batch_no' => ["Batch '{$newBatchNo}' already exists for this product/variant."],
                ]);
            }

            $newQtyReceived = (int) $data['qty_received'];
            if ($newQtyReceived < (int) $locked->qty_allocated) {
                throw ValidationException::withMessages([
                    'qty_received' => ["Received quantity ({$newQtyReceived}) cannot be less than already allocated units ({$locked->qty_allocated})."],
                ]);
            }

            $locked->update([
                'batch_no' => $newBatchNo,
                'mfg_date' => $data['mfg_date'],
                'expiry_date' => $data['expiry_date'],
                'manufacturer_name' => trim((string) $data['manufacturer_name']),
                'qty_received' => $newQtyReceived,
                'qty_available' => max(0, $newQtyReceived - (int) $locked->qty_allocated),
                'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : $locked->is_active,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            $this->recalculateSellableStock($locked->product_id, $locked->product_variant_id);

            return $locked->fresh();
        });
    }

    /** Activates or quarantines a batch and immediately updates sellable storefront stock. */
    public function toggleBatchStatus(InventoryBatch $batch, bool $active): InventoryBatch
    {
        return DB::transaction(function () use ($batch, $active): InventoryBatch {
            $locked = InventoryBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $locked->update(['is_active' => $active]);
            $this->recalculateSellableStock($locked->product_id, $locked->product_variant_id);

            return $locked->fresh();
        });
    }

    /** Deletes an unused batch; blocks deletion if order allocations reference it. */
    public function deleteBatch(InventoryBatch $batch): void
    {
        DB::transaction(function () use ($batch): void {
            $locked = InventoryBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($locked->qty_allocated > 0 || $locked->allocations()->exists()) {
                throw ValidationException::withMessages([
                    'batch' => ['Cannot delete a batch that is linked to order allocations. Deactivate/quarantine it instead to preserve traceability.'],
                ]);
            }

            $productId = (int) $locked->product_id;
            $variantId = $locked->product_variant_id ? (int) $locked->product_variant_id : null;
            $locked->delete();

            $remainingBatchesExist = InventoryBatch::query()
                ->where('product_id', $productId)
                ->when(
                    $variantId !== null,
                    fn ($q) => $q->where('product_variant_id', $variantId),
                    fn ($q) => $q->whereNull('product_variant_id')
                )
                ->exists();

            if (! $remainingBatchesExist) {
                $inventory = $this->lockInventoryRow($productId, $variantId);
                if ($inventory) {
                    $inventory->update([
                        'is_batch_tracked' => true,
                        'unallocated_batch_qty' => 0,
                        'stock_qty' => 0,
                        'is_in_stock' => ! $inventory->track_stock,
                    ]);
                    $this->recalculateParentAggregate($productId);
                    $this->flushStorefrontCacheAfterCommit();
                }

                return;
            }

            $this->recalculateSellableStock($productId, $variantId);
        });
    }

    /**
     * Synchronizes aggregate sellable `inventories.stock_qty` strictly from active non-expired batches
     * minus any unallocated demand held for placed orders, then keeps parent aggregate and storefront cache fresh.
     */
    public function recalculateSellableStock(int $productId, ?int $variantId): int
    {
        $inventory = $this->lockInventoryRow($productId, $variantId);
        if (! $inventory) {
            if ($variantId === null && ProductVariant::where('product_id', $productId)->where('is_active', true)->exists()) {
                $this->recalculateParentAggregate($productId);

                return (int) (Inventory::where('product_id', $productId)->whereNull('product_variant_id')->value('stock_qty') ?? 0);
            }

            return 0;
        }

        if ($variantId === null && ProductVariant::where('product_id', $productId)->where('is_active', true)->exists()) {
            $this->recalculateParentAggregate($productId);

            return (int) ($inventory->fresh()?->stock_qty ?? 0);
        }

        if (! $inventory->is_batch_tracked) {
            return max(0, (int) $inventory->stock_qty - (int) $inventory->reserved_qty);
        }

        $validShelfQty = (int) InventoryBatch::query()
            ->where('product_id', $productId)
            ->when(
                $variantId !== null,
                fn ($q) => $q->where('product_variant_id', $variantId),
                fn ($q) => $q->whereNull('product_variant_id')
            )
            ->active()
            ->notExpired($this->minShelfDays())
            ->sum('qty_available');

        $unallocatedHold = max(0, (int) $inventory->unallocated_batch_qty);
        $sellable = max(0, $validShelfQty - $unallocatedHold);

        $inventory->update([
            'stock_qty' => $sellable,
            'is_in_stock' => $inventory->track_stock ? ($sellable > 0) : true,
        ]);

        if ($variantId !== null) {
            $this->recalculateParentAggregate($productId);
        } else {
            $this->flushStorefrontCacheAfterCommit();
        }

        return $sellable;
    }

    /** Re-sums active child variant sellable stock + any direct batches onto the parent (null-variant) inventory row. */
    public function recalculateParentAggregate(int $productId): void
    {
        $product = Product::query()->select(['id', 'is_combo'])->find($productId);
        if (! $product) {
            return;
        }

        $parentInventory = $this->lockInventoryRow($productId, null);
        if (! $parentInventory) {
            $parentInventory = Inventory::create([
                'product_id' => $productId,
                'product_variant_id' => null,
                'track_stock' => ! $product->is_combo,
                'is_batch_tracked' => true,
                'stock_qty' => 0,
                'reserved_qty' => 0,
                'unallocated_batch_qty' => 0,
                'low_stock_threshold' => 5,
                'is_in_stock' => (bool) $product->is_combo,
            ]);
        }

        // Virtual combos derive availability dynamically from their child SKUs rather than self-stock.
        if ($product->is_combo) {
            $parentInventory->update([
                'track_stock' => false,
                'is_batch_tracked' => true,
                'stock_qty' => 0,
                'is_in_stock' => true,
            ]);
            $this->flushStorefrontCacheAfterCommit();

            return;
        }

        $hasVariants = ProductVariant::where('product_id', $productId)->exists();
        $totalVariantStock = 0;
        if ($hasVariants) {
            $totalVariantStock = (int) Inventory::query()
                ->where('product_id', $productId)
                ->whereHas('productVariant', fn ($q) => $q->where('is_active', true))
                ->sum('stock_qty');
        }

        $directValidShelfQty = (int) InventoryBatch::query()
            ->where('product_id', $productId)
            ->whereNull('product_variant_id')
            ->active()
            ->notExpired($this->minShelfDays())
            ->sum('qty_available');

        $directSellable = max(0, $directValidShelfQty - max(0, (int) $parentInventory->unallocated_batch_qty));
        $combinedTotal = max(0, $totalVariantStock + $directSellable);

        if (! $parentInventory->is_batch_tracked && ! $hasVariants) {
            return;
        }

        $parentInventory->update([
            'stock_qty' => $combinedTotal,
            'is_in_stock' => $parentInventory->track_stock ? ($combinedTotal > 0) : true,
        ]);

        $this->flushStorefrontCacheAfterCommit();
    }

    /** Synchronizes all batch-tracked SKUs & parent rollups so expired batches immediately stop selling. */
    public function recalculateAllActiveBatchedSkus(): int
    {
        $skus = Inventory::query()
            ->where('is_batch_tracked', true)
            ->orderByRaw('CASE WHEN product_variant_id IS NULL THEN 1 ELSE 0 END')
            ->get(['product_id', 'product_variant_id']);

        $count = 0;
        $productIds = [];
        foreach ($skus as $sku) {
            DB::transaction(function () use ($sku): void {
                $this->recalculateSellableStock(
                    (int) $sku->product_id,
                    $sku->product_variant_id ? (int) $sku->product_variant_id : null
                );
            });
            $productIds[(int) $sku->product_id] = true;
            $count++;
        }

        foreach (array_keys($productIds) as $productId) {
            DB::transaction(fn () => $this->recalculateParentAggregate($productId));
        }

        StorefrontCache::forgetCatalogAndHome();

        return $count;
    }

    private function flushStorefrontCacheAfterCommit(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(static fn () => StorefrontCache::forgetCatalogAndHome());

            return;
        }

        StorefrontCache::forgetCatalogAndHome();
    }

    /**
     * Expands an Order's items (expanding Combo Packs into child items) along with eligible batches and current allocations.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function expandOrderAllocationRequirements(Order $order): Collection
    {
        $order->loadMissing([
            'items.product.comboItems.childVariant.product',
            'items.productVariant',
            'items.batchAllocations.batch',
            'items.batchAllocations.allocatedBy',
        ]);

        $minShelf = $this->minShelfDays();
        $requirements = collect();

        foreach ($order->items as $item) {
            $product = $item->product;
            $isCombo = $product && $product->is_combo && $product->comboItems->isNotEmpty();

            if ($isCombo) {
                foreach ($product->comboItems as $comboItem) {
                    $childVariant = $comboItem->childVariant;
                    if (! $childVariant) {
                        continue;
                    }

                    $requiredQty = (int) $item->quantity * max(1, (int) $comboItem->quantity);
                    $requirements->push($this->buildRequirementEntry(
                        $item,
                        (int) $childVariant->product_id,
                        (int) $childVariant->id,
                        trim(($childVariant->product?->name ?? 'Item').' — '.$childVariant->name),
                        $childVariant->sku,
                        $requiredQty,
                        true,
                        $product->name,
                        $minShelf
                    ));
                }

                continue;
            }

            $label = trim($item->product_name ?: ($product?->name ?? 'Product'));
            $variantId = $item->product_variant_id ? (int) $item->product_variant_id : null;
            if ($variantId === null && $product && ! $product->is_combo) {
                $defaultVariantId = $product->variants()->where('is_active', true)->where('is_default', true)->value('id')
                    ?? $product->variants()->where('is_active', true)->orderBy('id')->value('id');
                if ($defaultVariantId) {
                    $variantId = (int) $defaultVariantId;
                }
            }

            $requirements->push($this->buildRequirementEntry(
                $item,
                (int) $item->product_id,
                $variantId,
                $label,
                $item->sku,
                (int) $item->quantity,
                false,
                null,
                $minShelf
            ));
        }

        return $requirements;
    }

    /**
     * Checks whether all batch-tracked items (and combo components) on an order have full batch allocations.
     *
     * @return array{complete: bool, missing: array<int, string>}
     */
    public function hasCompleteBatchAllocations(Order $order): array
    {
        $requirements = $this->expandOrderAllocationRequirements($order);
        $missing = [];

        foreach ($requirements as $req) {
            if (! $req['requires_batch_allocation']) {
                continue;
            }

            if ((int) $req['allocated_qty'] < (int) $req['required_qty']) {
                $remaining = (int) $req['required_qty'] - (int) $req['allocated_qty'];
                $missing[] = "{$req['component_name']} ({$remaining} remaining)";
            }
        }

        return [
            'complete' => empty($missing),
            'missing' => $missing,
        ];
    }

    /**
     * Manually allocates non-expired warehouse batches to order items (including split batches & expanded combos).
     *
     * @param  array<int|string, array<string, array<int|string, int|string>>>  $submittedAllocations
     */
    public function allocateOrderBatches(Order $order, array $submittedAllocations, int $adminId): void
    {
        DB::transaction(function () use ($order, $submittedAllocations, $adminId): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedOrder->status, ['cancelled', 'returned'], true)) {
                throw ValidationException::withMessages([
                    'order' => ['Cannot allocate batches to a cancelled or returned order.'],
                ]);
            }

            $requirements = $this->expandOrderAllocationRequirements($lockedOrder);
            $minShelf = $this->minShelfDays();
            $touchedSkus = [];

            foreach ($requirements as $req) {
                /** @var OrderItem $orderItem */
                $orderItem = $req['order_item'];
                $itemId = (string) $orderItem->id;
                $componentKey = $req['component_key'];

                if (! array_key_exists($itemId, $submittedAllocations) || ! array_key_exists($componentKey, $submittedAllocations[$itemId])) {
                    continue;
                }

                $batchMap = collect($submittedAllocations[$itemId][$componentKey] ?? [])
                    ->map(fn ($qty) => max(0, (int) $qty))
                    ->filter(fn (int $qty) => $qty > 0);

                $requestedTotal = (int) $batchMap->sum();
                $requiredQty = (int) $req['required_qty'];

                if ($requestedTotal > $requiredQty) {
                    throw ValidationException::withMessages([
                        "allocations.{$itemId}.{$componentKey}" => [
                            "Allocated quantity ({$requestedTotal}) for {$req['component_name']} cannot exceed ordered quantity ({$requiredQty}).",
                        ],
                    ]);
                }

                $componentProductId = (int) $req['component_product_id'];
                $componentVariantId = $req['component_variant_id'] ? (int) $req['component_variant_id'] : null;

                // Release active allocations for this specific component first (preserving audit history via released_at).
                $existingActive = OrderItemBatchAllocation::query()
                    ->where('order_item_id', $orderItem->id)
                    ->when(
                        $componentVariantId !== null,
                        fn ($q) => $q->where('component_variant_id', $componentVariantId),
                        fn ($q) => $q->whereNull('component_variant_id')->where('component_product_id', $componentProductId)
                    )
                    ->active()
                    ->lockForUpdate()
                    ->get();

                $previousAllocatedTotal = 0;
                foreach ($existingActive as $oldAlloc) {
                    $previousAllocatedTotal += (int) $oldAlloc->quantity;
                    $oldBatch = InventoryBatch::query()->whereKey($oldAlloc->inventory_batch_id)->lockForUpdate()->first();
                    if ($oldBatch) {
                        $oldBatch->update([
                            'qty_available' => (int) $oldBatch->qty_available + (int) $oldAlloc->quantity,
                            'qty_allocated' => max(0, (int) $oldBatch->qty_allocated - (int) $oldAlloc->quantity),
                        ]);
                    }
                    $oldAlloc->update(['released_at' => now()]);
                }

                // Allocate requested batches after validating expiry, active state, ownership, and available stock.
                $now = now();
                foreach ($batchMap as $batchId => $qty) {
                    $batch = InventoryBatch::query()->whereKey((int) $batchId)->lockForUpdate()->first();

                    if (! $batch || (int) $batch->product_id !== $componentProductId || (int) ($batch->product_variant_id ?? 0) !== (int) ($componentVariantId ?? 0)) {
                        throw ValidationException::withMessages([
                            "allocations.{$itemId}.{$componentKey}" => ["Selected batch #{$batchId} does not belong to {$req['component_name']}."],
                        ]);
                    }

                    if (! $batch->isEffectivelyActive()) {
                        throw ValidationException::withMessages([
                            "allocations.{$itemId}.{$componentKey}" => ["Batch {$batch->batch_no} is quarantined/inactive and cannot be used for processing."],
                        ]);
                    }

                    if ($batch->isExpired($minShelf)) {
                        throw ValidationException::withMessages([
                            "allocations.{$itemId}.{$componentKey}" => ["Batch {$batch->batch_no} (Exp: {$batch->expiry_date?->format('d M Y')}) is expired and blocked from order processing."],
                        ]);
                    }

                    if ((int) $batch->qty_available < $qty) {
                        throw ValidationException::withMessages([
                            "allocations.{$itemId}.{$componentKey}" => ["Batch {$batch->batch_no} only has {$batch->qty_available} unit(s) available (requested {$qty})."],
                        ]);
                    }

                    $batch->update([
                        'qty_available' => (int) $batch->qty_available - $qty,
                        'qty_allocated' => (int) $batch->qty_allocated + $qty,
                    ]);

                    OrderItemBatchAllocation::create([
                        'order_id' => $lockedOrder->id,
                        'order_item_id' => $orderItem->id,
                        'component_product_id' => $componentProductId,
                        'component_variant_id' => $componentVariantId,
                        'inventory_batch_id' => $batch->id,
                        'quantity' => $qty,
                        'batch_no' => $batch->batch_no,
                        'mfg_date' => $batch->mfg_date,
                        'expiry_date' => $batch->expiry_date,
                        'manufacturer_name' => $batch->manufacturer_name,
                        'allocated_by' => $adminId,
                        'allocated_at' => $now,
                    ]);
                }

                // Reconcile unallocated_batch_qty hold on Inventory so sellable stock_qty stays exact (no double deduction).
                $snapshot = $orderItem->item_snapshot ?? [];
                $batchHolds = $snapshot['batch_hold'] ?? [];
                $initialHold = array_key_exists($componentKey, $batchHolds)
                    ? (int) $batchHolds[$componentKey]
                    : null;

                if ($initialHold !== null) {
                    $holdBefore = max(0, $initialHold - $previousAllocatedTotal);
                    $holdAfter = max(0, $initialHold - $requestedTotal);
                    $holdDelta = $holdAfter - $holdBefore;

                    if ($holdDelta !== 0) {
                        $inventory = $this->lockInventoryRow($componentProductId, $componentVariantId);
                        if ($inventory) {
                            $inventory->update([
                                'unallocated_batch_qty' => max(0, (int) $inventory->unallocated_batch_qty + $holdDelta),
                            ]);
                        }
                    }
                }

                $touchedSkus[$componentKey] = [$componentProductId, $componentVariantId];
            }

            foreach ($touchedSkus as [$prodId, $varId]) {
                $this->recalculateSellableStock($prodId, $varId);
            }
        });
    }

    /** Releases active batch allocations and unallocated holds back to stock when an order is cancelled or deleted. */
    public function releaseOrderAllocations(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $touchedSkus = [];

            $activeAllocations = OrderItemBatchAllocation::query()
                ->where('order_id', $order->id)
                ->active()
                ->lockForUpdate()
                ->get();

            foreach ($activeAllocations as $allocation) {
                $batch = InventoryBatch::query()->whereKey($allocation->inventory_batch_id)->lockForUpdate()->first();
                if ($batch) {
                    $batch->update([
                        'qty_available' => (int) $batch->qty_available + (int) $allocation->quantity,
                        'qty_allocated' => max(0, (int) $batch->qty_allocated - (int) $allocation->quantity),
                    ]);
                    $key = $this->componentKey((int) $batch->product_id, $batch->product_variant_id ? (int) $batch->product_variant_id : null);
                    $touchedSkus[$key] = [(int) $batch->product_id, $batch->product_variant_id ? (int) $batch->product_variant_id : null];
                }

                $allocation->update(['released_at' => now()]);
            }

            $order->loadMissing('items');
            foreach ($order->items as $item) {
                $snapshot = $item->item_snapshot ?? [];
                $holds = $snapshot['batch_hold'] ?? [];
                if (empty($holds)) {
                    continue;
                }

                $itemActiveByKey = $activeAllocations->where('order_item_id', $item->id)
                    ->groupBy(fn (OrderItemBatchAllocation $a) => $this->componentKey((int) $a->component_product_id, $a->component_variant_id ? (int) $a->component_variant_id : null))
                    ->map(fn ($group) => (int) $group->sum('quantity'));

                foreach ($holds as $componentKey => $heldQty) {
                    $alreadyAllocated = (int) ($itemActiveByKey[$componentKey] ?? 0);
                    $remainingHold = max(0, (int) $heldQty - $alreadyAllocated);
                    [$prodId, $varId] = $this->parseComponentKey($componentKey);

                    if ($remainingHold > 0 && $prodId > 0) {
                        $inventory = $this->lockInventoryRow($prodId, $varId);
                        if ($inventory) {
                            $inventory->update([
                                'unallocated_batch_qty' => max(0, (int) $inventory->unallocated_batch_qty - $remainingHold),
                            ]);
                            $touchedSkus[$componentKey] = [$prodId, $varId];
                        }
                    }
                }

                $snapshot['batch_hold_released'] = $holds;
                unset($snapshot['batch_hold']);
                $item->updateQuietly(['item_snapshot' => $snapshot]);
            }

            foreach ($touchedSkus as [$prodId, $varId]) {
                $this->recalculateSellableStock($prodId, $varId);
            }
        });
    }

    /** Explicitly restocks returned units back to unexpired active batches when admin confirms seal intact. */
    public function restockReturnedItemsToBatch(Order $order, Collection $returnedItems): int
    {
        $restockedUnits = 0;

        DB::transaction(function () use ($order, $returnedItems, &$restockedUnits): void {
            $minShelf = $this->minShelfDays();
            $touchedSkus = [];

            foreach ($returnedItems as $returnItem) {
                $qtyToRestock = max(0, (int) $returnItem->quantity);
                if ($qtyToRestock <= 0 || ! $returnItem->order_item_id) {
                    continue;
                }

                $allocations = OrderItemBatchAllocation::query()
                    ->where('order_id', $order->id)
                    ->where('order_item_id', $returnItem->order_item_id)
                    ->active()
                    ->lockForUpdate()
                    ->get();

                $allOrderItemAllocations = OrderItemBatchAllocation::query()
                    ->where('order_id', $order->id)
                    ->where('order_item_id', $returnItem->order_item_id)
                    ->get();

                $groupedByComponent = $allocations->groupBy(
                    fn (OrderItemBatchAllocation $a) => $this->componentKey((int) $a->component_product_id, $a->component_variant_id ? (int) $a->component_variant_id : null)
                );

                foreach ($groupedByComponent as $componentKey => $componentAllocations) {
                    $orderItem = $returnItem->orderItem;
                    $perUnitMultiplier = 1;
                    if ($orderItem && (int) $orderItem->quantity > 0) {
                        $totalComponentOrdered = (int) $allOrderItemAllocations
                            ->filter(fn (OrderItemBatchAllocation $a) => $this->componentKey((int) $a->component_product_id, $a->component_variant_id ? (int) $a->component_variant_id : null) === $componentKey)
                            ->sum('quantity');
                        $perUnitMultiplier = max(1, (int) round($totalComponentOrdered / (int) $orderItem->quantity));
                    }

                    $remainingForComponent = $qtyToRestock * $perUnitMultiplier;

                    foreach ($componentAllocations as $allocation) {
                        if ($remainingForComponent <= 0) {
                            break;
                        }

                        $batch = InventoryBatch::query()->with('manufacturingBatch')->whereKey($allocation->inventory_batch_id)->lockForUpdate()->first();
                        if (! $batch || ! $batch->isEffectivelyActive() || $batch->isExpired($minShelf)) {
                            continue;
                        }

                        $credit = min($remainingForComponent, (int) $allocation->quantity);
                        if ($credit <= 0) {
                            continue;
                        }

                        $batch->update([
                            'qty_available' => (int) $batch->qty_available + $credit,
                            'qty_allocated' => max(0, (int) $batch->qty_allocated - $credit),
                        ]);

                        if ($credit >= (int) $allocation->quantity) {
                            $allocation->update(['released_at' => now()]);
                        } else {
                            $allocation->update(['quantity' => (int) $allocation->quantity - $credit]);
                        }

                        $remainingForComponent -= $credit;
                        $restockedUnits += $credit;
                        $touchedSkus[$componentKey] = [(int) $batch->product_id, $batch->product_variant_id ? (int) $batch->product_variant_id : null];
                    }
                }
            }

            foreach ($touchedSkus as [$prodId, $varId]) {
                $this->recalculateSellableStock($prodId, $varId);
            }
        });

        return $restockedUnits;
    }

    public function componentKey(int $productId, ?int $variantId): string
    {
        return $variantId !== null ? "v_{$variantId}" : "p_{$productId}";
    }

    /** @return array{0: int, 1: int|null} */
    private function parseComponentKey(string $key): array
    {
        if (str_starts_with($key, 'v_')) {
            $varId = (int) substr($key, 2);
            $prodId = (int) ProductVariant::whereKey($varId)->value('product_id');

            return [$prodId, $varId];
        }

        if (str_starts_with($key, 'p_')) {
            return [(int) substr($key, 2), null];
        }

        return [0, null];
    }

    private function resolveDefaultVariantId(int $productId): ?int
    {
        $variantId = ProductVariant::query()
            ->where('product_id', $productId)
            ->orderByDesc('is_active')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->value('id');

        return $variantId ? (int) $variantId : null;
    }

    private function ensureBatchTrackedInventory(int $productId, ?int $variantId): Inventory
    {
        $inventory = $this->lockInventoryRow($productId, $variantId);
        if ($inventory) {
            if (! $inventory->is_batch_tracked || ! $inventory->track_stock) {
                $inventory->update([
                    'is_batch_tracked' => true,
                    'track_stock' => true,
                ]);
            }

            return $inventory;
        }

        return Inventory::create([
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'track_stock' => true,
            'is_batch_tracked' => true,
            'stock_qty' => 0,
            'reserved_qty' => 0,
            'unallocated_batch_qty' => 0,
            'low_stock_threshold' => 5,
            'is_in_stock' => false,
        ]);
    }

    private function lockInventoryRow(int $productId, ?int $variantId): ?Inventory
    {
        return Inventory::query()
            ->where('product_id', $productId)
            ->when(
                $variantId !== null,
                fn ($q) => $q->where('product_variant_id', $variantId),
                fn ($q) => $q->whereNull('product_variant_id')
            )
            ->lockForUpdate()
            ->first();
    }

    /** @return array<string, mixed> */
    private function buildRequirementEntry(
        OrderItem $item,
        int $componentProductId,
        ?int $componentVariantId,
        string $componentName,
        ?string $sku,
        int $requiredQty,
        bool $isComboChild,
        ?string $parentComboName,
        int $minShelf
    ): array {
        $componentKey = $this->componentKey($componentProductId, $componentVariantId);

        $activeAllocations = $item->batchAllocations
            ->filter(fn (OrderItemBatchAllocation $a) => $a->released_at === null
                && (int) $a->component_product_id === $componentProductId
                && (int) ($a->component_variant_id ?? 0) === (int) ($componentVariantId ?? 0))
            ->values();

        $allBatches = InventoryBatch::query()
            ->with('manufacturingBatch:id,is_active')
            ->where('product_id', $componentProductId)
            ->when(
                $componentVariantId !== null,
                fn ($q) => $q->where('product_variant_id', $componentVariantId),
                fn ($q) => $q->whereNull('product_variant_id')
            )
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->get();

        $inventory = Inventory::query()
            ->where('product_id', $componentProductId)
            ->when(
                $componentVariantId !== null,
                fn ($q) => $q->where('product_variant_id', $componentVariantId),
                fn ($q) => $q->whereNull('product_variant_id')
            )
            ->first();

        $requiresBatch = ($inventory && $inventory->is_batch_tracked) || $allBatches->isNotEmpty();

        $eligibleBatches = $allBatches->filter(function (InventoryBatch $batch) use ($minShelf, $activeAllocations) {
            if (! $batch->isEffectivelyActive() || $batch->isExpired($minShelf)) {
                return false;
            }
            $currentlyPicked = (int) ($activeAllocations->firstWhere('inventory_batch_id', $batch->id)?->quantity ?? 0);

            return ((int) $batch->qty_available + $currentlyPicked) > 0;
        })->values();

        return [
            'order_item' => $item,
            'component_key' => $componentKey,
            'component_product_id' => $componentProductId,
            'component_variant_id' => $componentVariantId,
            'component_name' => $componentName,
            'sku' => $sku,
            'required_qty' => $requiredQty,
            'allocated_qty' => (int) $activeAllocations->sum('quantity'),
            'is_combo_child' => $isComboChild,
            'parent_combo_name' => $parentComboName,
            'requires_batch_allocation' => $requiresBatch,
            'allocations' => $activeAllocations,
            'eligible_batches' => $eligibleBatches,
            'all_batches' => $allBatches,
        ];
    }

    /**
     * Returns active unexpired InventoryBatch IDs whose expiry falls within their product's configured alert window.
     *
     * @return array<int, int>
     */
    public function expiringBatchIds(bool $onlyWithAvailableQty = true): array
    {
        $maxAlertDays = max(30, (int) (Product::max('expiry_alert_days') ?? 30));
        $today = Carbon::today();
        $upperBound = $today->copy()->addDays($maxAlertDays)->toDateString();

        return InventoryBatch::query()
            ->active()
            ->with('product:id,expiry_alert_days')
            ->when($onlyWithAvailableQty, fn ($q) => $q->where('qty_available', '>', 0))
            ->whereDate('expiry_date', '>', $today->toDateString())
            ->whereDate('expiry_date', '<=', $upperBound)
            ->get(['id', 'product_id', 'expiry_date'])
            ->filter(fn (InventoryBatch $batch) => $batch->isExpiringSoon($batch->product?->effectiveExpiryAlertDays() ?? 30))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Returns active non-combo SKUs whose live unexpired sellable stock is at or below their configured threshold.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function lowStockSkus(): Collection
    {
        $products = Product::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('is_combo', false)->orWhereNull('is_combo'))
            ->with([
                'inventory',
                'variants' => fn ($vq) => $vq->where('is_active', true)->withLiveStock(),
            ])
            ->withLiveStock()
            ->get();

        $alerts = collect();

        foreach ($products as $product) {
            if ($product->variants->isNotEmpty()) {
                $trackedAnyVariant = false;
                foreach ($product->variants as $variant) {
                    $stock = $variant->liveSellableStock();
                    if ($stock === null) {
                        continue;
                    }
                    $trackedAnyVariant = true;
                    $threshold = $variant->effectiveLowStockThreshold();
                    if ($stock <= $threshold) {
                        $alerts->push([
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'variant_id' => $variant->id,
                            'variant_name' => $variant->name,
                            'sku' => $variant->sku ?: $product->sku,
                            'stock' => $stock,
                            'threshold' => $threshold,
                        ]);
                    }
                }

                if ($trackedAnyVariant) {
                    continue;
                }
            }

            $parentInv = $product->inventory;
            if (! $parentInv || ! $parentInv->track_stock) {
                continue;
            }
            $stock = $parentInv->is_batch_tracked
                ? $product->directUnallocatedBatchStock()
                : max(0, (int) $parentInv->stock_qty - max(0, (int) $parentInv->reserved_qty));
            $threshold = $product->effectiveLowStockThreshold();
            if ($stock <= $threshold) {
                $alerts->push([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'variant_id' => null,
                    'variant_name' => null,
                    'sku' => $product->sku,
                    'stock' => $stock,
                    'threshold' => $threshold,
                ]);
            }
        }

        return $alerts->sortBy('stock')->values();
    }
}
