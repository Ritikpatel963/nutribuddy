<?php

namespace App\Console\Commands;

use App\Services\InventoryBatchService;
use Illuminate\Console\Command;

class ExpireInventoryBatches extends Command
{
    protected $signature = 'inventory:expire-batches';

    protected $description = 'Recalculate sellable inventory for batch-tracked SKUs so expired batches stop selling.';

    public function handle(InventoryBatchService $batchService): int
    {
        $updatedSkus = $batchService->recalculateAllActiveBatchedSkus();
        $this->info("Synchronized {$updatedSkus} batch-tracked SKU inventory record(s).");

        return self::SUCCESS;
    }
}
