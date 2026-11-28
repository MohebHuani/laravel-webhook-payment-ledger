<?php

use Illuminate\Support\Facades\DB;

it('accepts financial write arguments only from JSON bodies', function () {
    $token = bin2hex(random_bytes(32));
    DB::table('merchant_credentials')->insert([
        'merchant_id' => 'transport-fixture',
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addMinutes(5),
    ]);
    $headers = ['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => 'transport'];
    $this->postJson('/api/v1/payment-intents?format=pretty', [], $headers)->assertBadRequest();
    $this->post('/api/v1/payment-intents', [], $headers)->assertUnsupportedMediaType();
    $this->postJson('/api/v1/webhooks/demo?format=pretty', [])->assertBadRequest();
    $this->post('/api/v1/webhooks/demo', [])->assertUnsupportedMediaType();
    foreach (['idempotency_keys', 'payment_intents', 'webhook_events', 'ledger_entries'] as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }
});
