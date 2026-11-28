<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('accepts a signed capture once and rejects a modified signature', function () {
    config(['services.payments.webhook_secret' => 'test-only-secret']);
    $id = (string) Str::uuid();
    DB::table('payment_intents')->insert(['id' => $id, 'merchant_id' => 'm1', 'amount_minor' => 500, 'currency' => 'USD', 'status' => 'pending']);
    $body = json_encode(['event_id' => 'e1', 'event_type' => 'payment.captured', 'payment_intent_id' => $id, 'amount_minor' => 500, 'currency' => 'USD']);
    $ts = (string) time();
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts, 'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$body, 'test-only-secret')];
    $this->call('POST', '/api/v1/webhooks/demo', [], [], [], $headers, $body)->assertStatus(202);
    $this->call('POST', '/api/v1/webhooks/demo', [], [], [], $headers, $body)->assertStatus(202)->assertJsonPath('status', 'duplicate_ignored');
    expect(DB::table('ledger_entries')->count())->toBe(2);
    expect(DB::table('payment_intents')->where('id', $id)->value('status'))->toBe('captured');
    $this->call('POST', '/api/v1/webhooks/demo', [], [], [], $headers, str_replace('500', '600', $body))->assertStatus(401);
});
