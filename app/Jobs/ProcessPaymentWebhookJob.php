<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Payments\Services\LedgerService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class ProcessPaymentWebhookJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 900;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 120, 300];

    public function __construct(public readonly int $webhookEventId) {}

    public function uniqueId(): string
    {
        return 'webhook-event-'.$this->webhookEventId;
    }

    public function handle(LedgerService $ledger): void
    {
        DB::transaction(function () use ($ledger): void {
            $event = DB::table('webhook_events')->where('id', $this->webhookEventId)->lockForUpdate()->first();
            if ($event === null || $event->processing_status !== 'queued') {
                return;
            }
            if ($event->event_type !== 'payment.captured') {
                throw new RuntimeException('Unsupported stored event type.');
            }
            $payload = json_decode($event->payload, true, 512, JSON_THROW_ON_ERROR);
            $ledger->recordCapture((string) $payload['payment_intent_id'], (int) $payload['amount_minor'], (string) $payload['currency']);
            DB::table('webhook_events')->where('id', $this->webhookEventId)
                ->update(['processing_status' => 'processed', 'processed_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    public function failed(?Throwable $reason): void
    {
        DB::table('webhook_events')->where('id', $this->webhookEventId)->where('processing_status', 'queued')
            ->update(['processing_status' => 'failed', 'updated_at' => now()]);
    }
}
