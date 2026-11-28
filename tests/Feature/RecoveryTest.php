<?php

use App\Domain\Payments\Services\LedgerService;
use App\Jobs\ProcessPaymentWebhookJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('detects missing postings and balanced postings with incorrect intent economics', function () {
    $id = (string) Str::uuid();
    DB::table('payment_intents')->insert(['id' => $id, 'merchant_id' => 'm', 'amount_minor' => 510, 'currency' => 'USD', 'status' => 'captured']);
    $this->artisan('ledger:reconcile')->expectsOutput('inconsistent_intents=1')->assertFailed();
    $g = (string) Str::uuid();
    foreach (['debit', 'credit'] as $direction) {
        DB::table('ledger_entries')->insert(['payment_intent_id' => $id, 'transaction_group_id' => $g, 'account_code' => 'fixture', 'direction' => $direction, 'amount_minor' => 710, 'currency' => 'EUR']);
    }
    $this->artisan('ledger:reconcile')->expectsOutput('unbalanced_groups=0 stale_pending=0')->expectsOutput('inconsistent_intents=1')->assertFailed();
});

it('retains an out-of-order event and redrives after the local intent exists', function () {
    $id = (string) Str::uuid();
    $body = json_encode(['payment_intent_id' => $id, 'amount_minor' => 300, 'currency' => 'USD'], JSON_THROW_ON_ERROR);
    $event = DB::table('webhook_events')->insertGetId(['provider' => 'demo', 'external_event_id' => 'event-order', 'event_type' => 'payment.captured', 'payload' => $body, 'payload_hash' => hash('sha256', $body), 'created_at' => now(), 'updated_at' => now()]);
    $job = new ProcessPaymentWebhookJob($event);
    expect(fn () => $job->handle(new LedgerService))->toThrow(RuntimeException::class);
    expect(DB::table('ledger_entries')->count())->toBe(0)->and(DB::table('webhook_events')->value('processing_status'))->toBe('queued');
    $job->failed(new RuntimeException('fixture'));
    expect(DB::table('webhook_events')->value('processing_status'))->toBe('failed');
    DB::table('payment_intents')->insert(['id' => $id, 'merchant_id' => 'm', 'amount_minor' => 300, 'currency' => 'USD', 'status' => 'pending']);
    $this->artisan('ledger:recover', ['--failed-id' => (string) $event])->assertSuccessful();
    $job->failed(null);
    $job->handle(new LedgerService);
    expect(DB::table('ledger_entries')->count())->toBe(2)->and(DB::table('webhook_events')->value('processing_status'))->toBe('processed');
    $this->artisan('ledger:reconcile')->expectsOutput('inconsistent_intents=0')->assertSuccessful();
    $this->artisan('ledger:recover', ['--failed-id' => (string) $event])->assertFailed();
});
