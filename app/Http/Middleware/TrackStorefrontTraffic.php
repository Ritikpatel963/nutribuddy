<?php

namespace App\Http\Middleware;

use App\Models\StorefrontTrafficDaily;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts unique daily storefront visitor sessions for dashboard conversion-rate analytics.
 */
class TrackStorefrontTraffic
{
    private const SESSION_KEY = 'nb_tracked_visit_date';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldTrack($request, $response)) {
            return $response;
        }

        try {
            if (! Schema::hasTable('storefront_traffic_daily')) {
                return $response;
            }

            $today = now()->toDateString();
            $isNewSession = $request->hasSession()
                ? $request->session()->get(self::SESSION_KEY) !== $today
                : true;

            StorefrontTrafficDaily::recordHit($isNewSession);

            if ($isNewSession && $request->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $today);
            }
        } catch (Throwable) {
            // Never interrupt storefront responses due to analytics counters.
        }

        return $response;
    }

    private function shouldTrack(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->ajax()) {
            return false;
        }

        if ($response->getStatusCode() >= 400) {
            return false;
        }

        if ($request->is('admin', 'admin/*', 'api/*', 'webhooks/*', 'payment/*', 'storage/*', 'up', 'signin', 'signup')) {
            return false;
        }

        $userAgent = (string) $request->userAgent();
        if ($userAgent !== '' && preg_match('/bot|crawl|spider|slurp|mediapartners|lighthouse/i', $userAgent)) {
            return false;
        }

        return true;
    }
}
