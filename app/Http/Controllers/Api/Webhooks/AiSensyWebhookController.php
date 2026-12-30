<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AiSensyWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $secret = (string) config('services.aisensy.webhook_secret');

        // Fail closed when webhook secret is unconfigured outside automated unit tests.
        if ($secret === '' && ! (app()->environment('testing') && app()->runningUnitTests())) {
            return response()->json(['message' => 'Webhook is not configured.'], 503);
        }

        if ($secret !== '' && ! hash_equals($secret, (string) $request->header('x-aisensy-secret', ''))) {
            return response()->json(['message' => 'Invalid webhook secret.'], 401);
        }

        Log::info('AiSensy webhook received.', [
            'event' => $request->header('x-aisensy-event') ?? $request->input('event') ?? $request->input('type'),
            'status' => $request->input('status'),
            'message_id' => $request->input('id') ?? $request->input('message_id'),
        ]);

        return response()->json(['ok' => true]);
    }
}
