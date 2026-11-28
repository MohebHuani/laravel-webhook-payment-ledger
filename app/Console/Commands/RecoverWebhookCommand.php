<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ProcessPaymentWebhookJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverWebhookCommand extends Command
{
    protected $signature = 'ledger:recover {--minutes=15} {--failed-id= : Explicitly redrive one inspected failed event}';

    protected $description = 'Redrive old queued events or one explicitly selected failed event';

    public function handle(): int
    {
        $id = $this->option('failed-id');
        if ($id !== null) {
            if (! ctype_digit((string) $id) || ! DB::table('webhook_events')->where('id', $id)->where('processing_status', 'failed')->update(['processing_status' => 'queued', 'updated_at' => now()])) {
                $this->error('No matching failed event.');

                return self::FAILURE;
            }
            ProcessPaymentWebhookJob::dispatch((int) $id);
            $this->line('redrive_candidates=1');

            return self::SUCCESS;
        }
        $n = 0;
        foreach (DB::table('webhook_events')->where('processing_status', 'queued')->where('updated_at', '<', now()->subMinutes(max(1, (int) $this->option('minutes'))))->lazyById(100) as $event) {
            ProcessPaymentWebhookJob::dispatch((int) $event->id);
            $n++;
        }
        $this->line("redrive_candidates={$n}");

        return self::SUCCESS;
    }
}
