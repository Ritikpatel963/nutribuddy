<?php

namespace App\Console\Commands;

use App\Models\DietSubscription;
use App\Services\Nutrition\PostPaymentChartService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateMonthlyDietCharts extends Command
{
    protected $signature = 'diet:generate-monthly-charts';

    protected $description = 'Generate the next monthly diet chart for active paid subscriptions whose current month has finished';

    public function handle(PostPaymentChartService $chartService): int
    {
        $generated = 0;

        DietSubscription::query()
            ->usable()
            ->where('payment_status', 'paid')
            ->with(['child', 'subscriptionPlan'])
            ->chunkById(100, function ($subscriptions) use ($chartService, &$generated): void {
                foreach ($subscriptions as $subscription) {
                    try {
                        if ($chartService->generateNextMonthlyChartIfDue($subscription)) {
                            $generated++;
                        }
                    } catch (\Throwable $e) {
                        Log::error('diet:generate-monthly-charts failed for subscription.', [
                            'subscription_id' => $subscription->id,
                            'exception' => $e,
                        ]);
                    }
                }
            });

        $this->info("Generated {$generated} monthly diet chart(s).");

        return self::SUCCESS;
    }
}
