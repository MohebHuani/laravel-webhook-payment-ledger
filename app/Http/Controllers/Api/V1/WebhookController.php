<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Jobs\ProcessPaymentWebhookJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WebhookController
{
    public function ingest(Request $request, string $provider): JsonResponse
    {
        $payload = $request->validate(['event_id' => ['required', 'string', 'max:128'], 'event_type' => ['required', 'in:payment.captured'], 'payment_intent_id' => ['required', 'uuid'], 'amount_minor' => ['required', 'integer', 'between:1,1000000000'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/D']]);
        $hash = hash('sha256', $request->getContent());
        $identity = ['provider' => $provider, 'external_event_id' => $payload['event_id']];
        $fresh = DB::table('webhook_events')->insertOrIgnore($identity + ['event_type' => $payload['event_type'], 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'payload_hash' => $hash, 'processing_status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
        $event = DB::table('webhook_events')->where($identity)->firstOrFail();
        abort_unless(hash_equals($event->payload_hash, $hash), 409, 'Event ID conflict');
        if ($fresh) {
            ProcessPaymentWebhookJob::dispatch((int) $event->id);
        }

        return response()->json(['status' => $fresh ? 'accepted' : 'duplicate_ignored', 'webhook_event_id' => $event->id], 202);
    }
}
