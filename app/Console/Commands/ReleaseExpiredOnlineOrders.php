<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cancels abandoned unpaid online-payment orders and releases reserved inventory via OrderObserver.
 */
class ReleaseExpiredOnlineOrders extends Command
{
    protected $signature = 'orders:release-expired-online {--minutes=30 : Age threshold in minutes before unpaid online orders expire}';

    protected $description = 'Cancel unpaid pending online-payment orders older than the configured grace window so held stock is released.';

    public function handle(): int
    {
        $minutes = max(5, (int) $this->option('minutes'));
        $cutoff = now()->subMinutes($minutes);
        $released = 0;

        Order::query()
            ->where('status', 'pending')
            ->whereIn('payment_method', ['cashfree', 'razorpay'])
            ->where('payment_status', '!=', 'paid')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use (&$released): void {
                foreach ($orders as $order) {
                    DB::transaction(function () use ($order, &$released): void {
                        $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();
                        if (! $locked || $locked->status !== 'pending' || $locked->payment_status === 'paid') {
                            return;
                        }

                        $previousStatus = $locked->status;
                        $previousFulfillmentStatus = $locked->fulfillment_status;

                        $locked->forceFill([
                            'status' => 'cancelled',
                            'payment_status' => 'failed',
                        ])->save();

                        $locked->payments()
                            ->whereIn('status', ['initiated', 'pending'])
                            ->update([
                                'status' => 'failed',
                                'notes' => 'Online payment window expired',
                            ]);

                        $locked->statusHistories()->create([
                            'from_status' => $previousStatus,
                            'to_status' => 'cancelled',
                            'from_fulfillment_status' => $previousFulfillmentStatus,
                            'to_fulfillment_status' => $locked->fulfillment_status,
                            'updated_by' => null,
                            'note' => 'Order automatically cancelled after unpaid online checkout expired.',
                        ]);

                        $released++;
                    });
                }
            });

        $this->info("Released {$released} expired online order(s).");

        return self::SUCCESS;
    }
}
