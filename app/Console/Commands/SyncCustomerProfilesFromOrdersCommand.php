<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SyncCustomerProfilesFromOrdersCommand extends Command
{
    protected $signature = 'customers:sync-profiles-from-orders {--dry-run : Report changes without updating rows}';

    protected $description = 'Backfills placeholder Customer XXXX names and empty emails from latest customer orders or saved addresses.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $updatedNames = 0;
        $updatedEmails = 0;

        User::query()
            ->where('role', 'customer')
            ->with([
                'orders' => fn ($q) => $q->latest('id')->select(['id', 'user_id', 'customer_name', 'billing_name', 'shipping_name', 'customer_email']),
                'customerAddresses' => fn ($q) => $q->latest('id')->select(['id', 'user_id', 'full_name', 'email']),
            ])
            ->chunkById(200, function ($users) use ($dryRun, &$updatedNames, &$updatedEmails): void {
                foreach ($users as $user) {
                    $latestOrder = $user->orders->first();
                    $latestAddress = $user->customerAddresses->first();
                    $candidateName = $latestOrder?->customer_name
                        ?: ($latestOrder?->billing_name ?: ($latestOrder?->shipping_name ?: $latestAddress?->full_name));
                    $candidateEmail = $latestOrder?->customer_email ?: $latestAddress?->email;

                    if ($user->hasPlaceholderName() && filled($candidateName) && ! User::isPlaceholderCustomerName($candidateName)) {
                        if ($dryRun) {
                            $updatedNames++;
                        } elseif ($user->syncNameFromInput($candidateName)) {
                            $updatedNames++;
                        }
                    }

                    if (! $user->email && filled($candidateEmail)) {
                        if ($dryRun) {
                            $updatedEmails++;
                        } elseif ($user->syncEmailIfEmpty($candidateEmail)) {
                            $updatedEmails++;
                        }
                    }
                }
            });

        $prefix = $dryRun ? '[DRY RUN] ' : '';
        $this->info("{$prefix}Synced {$updatedNames} customer name(s) and {$updatedEmails} email(s).");

        return self::SUCCESS;
    }
}
