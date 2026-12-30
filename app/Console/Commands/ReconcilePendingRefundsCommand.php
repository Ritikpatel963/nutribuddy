<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Payments\RefundProcessingService;
use Illuminate\Console\Command;

class ReconcilePendingRefundsCommand extends Command
{
    protected $signature = 'refunds:reconcile {--minutes=5 : Only check processing refunds older than N minutes}';

    protected $description = 'Poll Cashfree & Razorpay for in-flight refunds whose webhook has not arrived yet';

    public function handle(RefundProcessingService $refunds): int
    {
        $minutes = max(0, (int) $this->option('minutes'));
        $cutoff = now()->subMinutes($minutes);

        $pending = Payment::query()
            ->where('transaction_type', 'refund')
            ->whereIn('provider', ['cashfree', 'razorpay'])
            ->where('status', 'processing')
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit(100)
            ->get();

        $settled = 0;
        $failed = 0;

        foreach ($pending as $payment) {
            $res = $refunds->syncRefundStatus($payment, null);
            if (($res['status'] ?? '') === 'completed') {
                $settled++;
            } elseif (($res['status'] ?? '') === 'failed') {
                $failed++;
            } else {
                // Rotate still-processing refunds to the back of the queue so later rows are never starved.
                $payment->touch();
            }
        }

        $this->info("Checked {$pending->count()} pending refund(s): {$settled} completed, {$failed} failed.");

        return self::SUCCESS;
    }
}
