<?php

use App\Domain\Payments\Services\LedgerService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function ledgerHeaders(string $merchant, string $key = 'key'): array
{
    $token = bin2hex(random_bytes(32));
    DB::table('merchant_credentials')->insert(['merchant_id' => $merchant, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHour()]);

    return ['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $key];
}
it('requires a nonexpired merchant credential for each merchant route', function () {
    $headers = ledgerHeaders('one');
    DB::table('merchant_credentials')->update(['expires_at' => now()->subDay()]);
    foreach ([[], $headers] as $h) {
        $this->postJson('/api/v1/payment-intents', [], $h)->assertUnauthorized();
        $this->getJson('/api/v1/ledger/missing', $h)->assertUnauthorized();
    }
});
it('binds intent ownership and idempotency to the authenticated merchant', function () {
    $one = ledgerHeaders('one');
    $two = ledgerHeaders('two');
    $path = '/api/v1/payment-intents';
    $body = ['amount_minor' => 710, 'currency' => 'USD'];
    $first = $this->postJson($path, $body, $one)->assertCreated()->json('data.id');
    $this->postJson($path, $body, $one)->assertCreated()->assertJsonPath('data.id', $first);
    $this->postJson($path, ['amount_minor' => 711, 'currency' => 'USD'], $one)->assertConflict();
    $this->postJson($path, $body, $two)->assertCreated();
    expect(DB::table('payment_intents')->count())->toBe(2);
    $this->getJson("$path/$first", $one)->assertOk();
    $this->getJson("$path/$first", $two)->assertNotFound();
    $this->getJson("/api/v1/ledger/$first", $two)->assertNotFound();
    $this->getJson("/api/v1/ledger/$first", $one)->assertOk();
    $spoof = ledgerHeaders('three');
    $this->postJson($path, $body + ['merchant_id' => 'one'], $spoof)->assertUnprocessable();
    expect(DB::table('idempotency_keys')->where('merchant_id', 'three')->exists())->toBeFalse();
});
it('rejects malformed payments and allows correcting rejected input', function () {
    $h = ledgerHeaders('m');
    $p = '/api/v1/payment-intents';
    $this->postJson($p, ['amount_minor' => 0, 'currency' => 'usd'], $h)->assertUnprocessable();
    $this->postJson($p, ['amount_minor' => 500, 'currency' => 'USD'], $h)->assertCreated();
});
it('rejects mismatched captures and illegal transitions without posting', function (int $amount, string $cur, string $state) {
    $id = (string) Str::uuid();
    DB::table('payment_intents')->insert(['id' => $id, 'merchant_id' => 'm', 'amount_minor' => 100, 'currency' => 'USD', 'status' => $state]);
    expect(fn () => (new LedgerService)->recordCapture($id, $amount, $cur))->toThrow(RuntimeException::class);
    expect(DB::table('ledger_entries')->count())->toBe(0);
})->with([[99, 'USD', 'pending'], [100, 'EUR', 'pending'], [100, 'USD', 'cancelled']]);
it('detects broken groups and rolls capture back after a posting failure', function () {
    $id = (string) Str::uuid();
    DB::table('payment_intents')->insert(['id' => $id, 'merchant_id' => 'm', 'amount_minor' => 500, 'currency' => 'USD', 'status' => 'pending']);
    DB::table('ledger_entries')->insert(['payment_intent_id' => $id, 'transaction_group_id' => (string) Str::uuid(), 'account_code' => 'test', 'direction' => 'credit', 'amount_minor' => 500, 'currency' => 'USD']);
    $this->artisan('ledger:reconcile')->expectsOutput('unbalanced_groups=1 stale_pending=0')->assertFailed();
    expect(fn () => (new LedgerService)->recordCapture($id, 500, 'USD'))->toThrow(QueryException::class);
    expect(DB::table('ledger_entries')->count())->toBe(1)->and(DB::table('payment_intents')->value('status'))->toBe('pending');
    expect(fn () => DB::table('ledger_entries')->update(['amount_minor' => 2]))->toThrow(QueryException::class);
    expect(fn () => DB::table('ledger_entries')->delete())->toThrow(QueryException::class);
});
