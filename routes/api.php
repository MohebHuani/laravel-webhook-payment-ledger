<?php

use App\Http\Controllers\Api\V1\LedgerController;
use App\Http\Controllers\Api\V1\PaymentIntentController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Middleware\AuthenticateMerchant;
use App\Http\Middleware\EnforceIdempotencyKey;
use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:120,1')->group(function (): void {
    Route::middleware(AuthenticateMerchant::class)->group(function (): void {
        Route::post('/payment-intents', [PaymentIntentController::class, 'store'])->middleware(EnforceIdempotencyKey::class);
        Route::get('/payment-intents/{id}', [PaymentIntentController::class, 'show']);
        Route::get('/ledger/{paymentIntentId}', [LedgerController::class, 'index']);
    });
    Route::post('/webhooks/{provider}', [WebhookController::class, 'ingest'])->middleware(VerifyWebhookSignature::class);
});
