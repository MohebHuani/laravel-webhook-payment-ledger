<?php

use Illuminate\Support\Facades\DB;

it('preserves other merchant and key reservations after a rejected request', function () {
    $a = bin2hex(random_bytes(32));
    $b = bin2hex(random_bytes(32));
    foreach (['a' => $a, 'b' => $b] as $merchant => $token) {
        DB::table('merchant_credentials')->insert(['merchant_id' => $merchant, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHour()]);
    }
    $path = '/api/v1/payment-intents';
    $body = ['amount_minor' => 500, 'currency' => 'USD'];
    $headers = ['Authorization' => 'Bearer '.$a, 'Idempotency-Key' => 'stable'];
    $id = $this->postJson($path, $body, $headers)->assertCreated()->json('data.id');
    $this->postJson($path, ['amount_minor' => 0, 'currency' => 'USD'], ['Authorization' => 'Bearer '.$b, 'Idempotency-Key' => 'invalid'])->assertUnprocessable();
    $this->postJson($path, $body, $headers)->assertCreated()->assertJsonPath('data.id', $id);
    expect(DB::table('idempotency_keys')->count())->toBe(1);
    expect(DB::table('payment_intents')->count())->toBe(1);
});
