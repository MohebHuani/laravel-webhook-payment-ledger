<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\CreatePaymentIntentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PaymentIntentController
{
    public function store(CreatePaymentIntentRequest $request): JsonResponse
    {
        $id = (string) Str::uuid();
        $data = $request->validated();

        DB::table('payment_intents')->insert([
            'id' => $id,
            'merchant_id' => $request->attributes->getString('merchant_id'),
            'external_ref' => $data['external_ref'] ?? null,
            'amount_minor' => (int) $data['amount_minor'],
            'currency' => $data['currency'],
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'data' => [
                'id' => $id,
                'status' => 'pending',
                'amount_minor' => (int) $data['amount_minor'],
                'currency' => $data['currency'],
            ],
        ], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $intent = DB::table('payment_intents')->where('merchant_id', $request->attributes->getString('merchant_id'))->where('id', $id)->first();
        if ($intent === null) {
            return response()->json(['error' => 'Payment intent not found'], 404);
        }

        return response()->json(['data' => $intent]);
    }
}
