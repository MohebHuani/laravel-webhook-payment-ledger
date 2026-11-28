<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LedgerController
{
    public function index(Request $request, string $paymentIntentId): JsonResponse
    {
        abort_unless(DB::table('payment_intents')->where('merchant_id', $request->attributes->getString('merchant_id'))->where('id', $paymentIntentId)->exists(), 404);

        return response()->json(['data' => DB::table('ledger_entries')->where('payment_intent_id', $paymentIntentId)->orderBy('id')->get()]);
    }
}
