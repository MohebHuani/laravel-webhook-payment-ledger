<?php

use App\Domain\Payments\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('maintains zero-sum double-entry ledger balance on capture', function () {
    $intentId = (string) Str::uuid();
    DB::table('payment_intents')->insert([
        'id' => $intentId,
        'merchant_id' => 'm_100',
        'amount_minor' => 15000,
        'currency' => 'USD',
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $service = new LedgerService;
    $service->recordCapture($intentId, 15000, 'USD');
    $second = $service->recordCapture($intentId, 15000, 'USD');

    expect($second)->toBe('already_captured');

    $debits = DB::table('ledger_entries')->where('direction', 'debit')->sum('amount_minor');
    $credits = DB::table('ledger_entries')->where('direction', 'credit')->sum('amount_minor');
    expect((string) $debits)->toBe((string) $credits)->and((string) $debits)->toBe('15000');
});
