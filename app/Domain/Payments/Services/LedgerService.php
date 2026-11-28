<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class LedgerService
{
    public function recordCapture(string $paymentIntentId, int $amountMinor, string $currency): string
    {
        if ($amountMinor <= 0) {
            throw new RuntimeException('Amount must be positive.');
        }

        return DB::transaction(function () use ($paymentIntentId, $amountMinor, $currency): string {
            $intent = DB::table('payment_intents')
                ->where('id', $paymentIntentId)
                ->lockForUpdate()
                ->first();

            if ($intent === null) {
                throw new RuntimeException('Payment intent not found.');
            }

            if ((int) $intent->amount_minor !== $amountMinor || $intent->currency !== $currency) {
                throw new RuntimeException('Capture amount or currency mismatch.');
            }
            if ($intent->status === 'captured') {
                return 'already_captured';
            }

            if ($intent->status !== 'pending') {
                throw new RuntimeException('Invalid transition to captured.');
            }
            $groupId = (string) Str::uuid();
            $now = now();

            DB::table('ledger_entries')->insert([
                [
                    'transaction_group_id' => $groupId,
                    'payment_intent_id' => $paymentIntentId,
                    'account_code' => 'gateway_clearing',
                    'direction' => 'debit',
                    'amount_minor' => $amountMinor,
                    'currency' => $currency,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'transaction_group_id' => $groupId,
                    'payment_intent_id' => $paymentIntentId,
                    'account_code' => 'merchant_payable:'.$intent->merchant_id,
                    'direction' => 'credit',
                    'amount_minor' => $amountMinor,
                    'currency' => $currency,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);

            DB::table('payment_intents')
                ->where('id', $paymentIntentId)
                ->update(['status' => 'captured', 'updated_at' => $now]);

            return $groupId;
        });
    }
}
