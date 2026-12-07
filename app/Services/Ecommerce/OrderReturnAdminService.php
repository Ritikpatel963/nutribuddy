<?php

namespace App\Services\Ecommerce;

use App\Models\OrderReturn;
use App\Services\InventoryBatchService;
use App\Services\Loyalty\CoinLedgerService;
use Illuminate\Support\Facades\DB;

/** Applies return review decisions and reconciles fully returned orders. */
class OrderReturnAdminService
{
    /** @param array{status: string, refund_amount: int|float|string, restock_to_batch?: bool|null, admin_note?: string|null} $data */
    public function updateStatus(OrderReturn $orderReturn, array $data, int $adminId): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $data, $adminId): OrderReturn {
            $orderReturn = OrderReturn::query()->whereKey($orderReturn->id)->lockForUpdate()->firstOrFail();
            $restockRequested = (bool) ($data['restock_to_batch'] ?? false);
            unset($data['restock_to_batch']);

            $orderReturn->update($data);

            $order = $orderReturn->order()->with('payments')->lockForUpdate()->first();
            if (! $order) {
                return $orderReturn;
            }

            if (in_array($orderReturn->status, ['approved', 'pickup_scheduled', 'pickup_done', 'in_transit', 'product_received'], true)) {
                $order->update(['admin_note' => $data['admin_note'] ?? $order->admin_note]);
            }

            if ($orderReturn->status === 'completed') {
                if ($restockRequested && ! $orderReturn->restocked_at) {
                    $orderReturn->loadMissing('items.orderItem');
                    $restockedUnits = app(InventoryBatchService::class)->restockReturnedItemsToBatch($order, $orderReturn->items);
                    $orderReturn->forceFill([
                        'restock_to_batch' => true,
                        'restocked_at' => now(),
                        'admin_note' => trim(($orderReturn->admin_note ? $orderReturn->admin_note."\n" : '')."Restocked {$restockedUnits} unit(s) back to original unexpired batch(es)."),
                    ])->save();
                }

                // R4: cancel Pending coins in proportion to the returned value (refund amount is not touched).
                app(CoinLedgerService::class)->cancelPendingForReturns($order);

                $order->load('items.returnItems.returnRequest');
                $orderedQty = (int) $order->items->sum('quantity');
                $returnedQty = (int) $order->items->sum(function ($item): int {
                    return $item->returnItems
                        ->filter(fn ($returnItem) => $returnItem->returnRequest?->status === 'completed')
                        ->sum('quantity');
                });
                $isFullyReturned = $returnedQty >= $orderedQty;

                if ($isFullyReturned) {
                    $order->update([
                        'status' => 'returned',
                        'payment_status' => $order->payment_method === 'cod' ? 'refunded' : $order->payment_status,
                    ]);
                }

                $latestPayment = $order->payments()->latest()->first();
                if ($isFullyReturned && $latestPayment && $order->payment_method === 'cod') {
                    $latestPayment->update([
                        'status' => 'refunded',
                        'notes' => trim(($latestPayment->notes ?? '').' | Return completed and refund processed'),
                    ]);
                }

                if ($isFullyReturned) {
                    $order->statusHistories()->create([
                        'from_status' => 'delivered',
                        'to_status' => 'returned',
                        'from_fulfillment_status' => $order->fulfillment_status,
                        'to_fulfillment_status' => $order->fulfillment_status,
                        'updated_by' => $adminId,
                        'note' => 'Order marked returned after all quantities were returned.',
                    ]);
                }
            }

            return $orderReturn;
        });
    }
}
