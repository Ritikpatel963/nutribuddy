<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

use Illuminate\Support\Facades\Schedule;

Schedule::command('diet:expire-subscriptions')->daily();
Schedule::command('diet:generate-monthly-charts')->dailyAt('01:00');
Schedule::command('coins:unlock-pending')->hourly();
Schedule::command('coins:expire')->daily();
Schedule::command('inventory:expire-batches')->hourly();
Schedule::command('orders:release-expired-online')->everyFifteenMinutes();
Schedule::command('refunds:reconcile')->everyFifteenMinutes();
