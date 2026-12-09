<?php

namespace App\Jobs;

use App\Services\Payments\RefundProcessingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessGatewayRefundJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public int $refundPaymentId,
        public ?int $actorId = null
    ) {
        $this->afterCommit();
    }

    public function handle(RefundProcessingService $refunds): void
    {
        $refunds->executeGatewayRefund($this->refundPaymentId, $this->actorId);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Async gateway refund job failed permanently.', [
            'refund_payment_id' => $this->refundPaymentId,
            'error' => $exception?->getMessage(),
        ]);

        if ($exception) {
            app(RefundProcessingService::class)->handleJobFinalFailure($this->refundPaymentId, $exception->getMessage(), $this->actorId);
        }
    }
}
