<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('merchant_id', 64)->index();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
        });
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key', 128);
            $table->string('merchant_id', 64);
            $table->unique(['merchant_id', 'key']);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('response_status');
            $table->json('response_body');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('payment_intents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('merchant_id', 64)->index();
            $table->string('external_ref', 128)->nullable();
            $table->unique(['merchant_id', 'external_ref']);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 32)->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('external_event_id', 128);
            $table->string('event_type', 64);
            $table->json('payload');
            $table->string('processing_status', 32)->default('queued');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_event_id']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('transaction_group_id')->index();
            $table->foreignUuid('payment_intent_id')->constrained('payment_intents');
            $table->unique(['payment_intent_id', 'direction']);
            $table->string('account_code', 96)->index();
            $table->enum('direction', ['debit', 'credit']);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payment_intents');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('merchant_credentials');
    }
};
