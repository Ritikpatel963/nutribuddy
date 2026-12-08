<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StorefrontTrafficDaily extends Model
{
    protected $table = 'storefront_traffic_daily';

    protected $fillable = [
        'traffic_date',
        'sessions_count',
        'page_views_count',
    ];

    protected function casts(): array
    {
        return [
            'traffic_date' => 'date',
            'sessions_count' => 'integer',
            'page_views_count' => 'integer',
        ];
    }

    public static function recordHit(bool $isNewSession, ?Carbon $at = null): void
    {
        $date = ($at ?? now())->toDateString();

        DB::transaction(function () use ($date, $isNewSession): void {
            DB::table('storefront_traffic_daily')->insertOrIgnore([
                'traffic_date' => $date,
                'sessions_count' => 0,
                'page_views_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $updates = [
                'page_views_count' => DB::raw('page_views_count + 1'),
                'updated_at' => now(),
            ];

            if ($isNewSession) {
                $updates['sessions_count'] = DB::raw('sessions_count + 1');
            }

            DB::table('storefront_traffic_daily')
                ->where('traffic_date', $date)
                ->update($updates);
        });
    }
}
