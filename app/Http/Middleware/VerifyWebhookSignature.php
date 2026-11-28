<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class VerifyWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        // Only the JSON body is covered by the signature or idempotency hash.
        abort_unless($request->isJson(), 415, 'JSON body required.');
        abort_if($request->query->count() !== 0, 400, 'Query parameters are not accepted.');

        $signature = (string) $request->header('X-Webhook-Signature', '');
        $timestamp = (int) $request->header('X-Webhook-Timestamp', '0');
        $provider = $request->route('provider');
        abort_unless($provider === 'demo', 401);
        abort_if(strlen($request->getContent()) > 16384, 413);
        $secret = (string) config('services.payments.webhook_secret', '');

        if ($secret === '' || $timestamp <= 0 || abs(time() - $timestamp) > 300) {
            return response()->json(['error' => 'Expired webhook timestamp'], 401);
        }

        $signedPayload = $timestamp.'.'.$request->getContent();
        $expected = hash_hmac('sha256', $signedPayload, $secret);

        $previous = (string) config('services.payments.previous_demo_secret', '');
        $currentMatch = hash_equals($expected, $signature);
        $previousMatch = $previous !== '' && hash_equals(hash_hmac('sha256', $signedPayload, $previous), $signature);
        if (! $currentMatch && ! $previousMatch) {
            return response()->json(['error' => 'Invalid webhook signature'], 401);
        }

        return $next($request);
    }
}
