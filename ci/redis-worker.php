<?php

declare(strict_types=1);

use App\Jobs\ProcessPaymentWebhookJob;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

function gate(bool $ok, string $message): void
{
    if (! $ok) {
        fwrite(STDERR, $message.PHP_EOL);
        exit(1);
    }
}

gate(getenv('GITHUB_ACTIONS') === 'true' && getenv('APP_ENV') === 'testing' && getenv('REDIS_HOST') === '127.0.0.1' && getenv('DB_HOST') === '127.0.0.1' && getenv('DB_DATABASE') === 'portfolio_ci' && extension_loaded('redis'), 'Requires isolated CI services.');
$root = dirname(__DIR__);
if (($argv[1] ?? '') !== 'dispatch') {
    $tag = 'ci-ledger-'.bin2hex(random_bytes(8));
    foreach (['REDIS_PREFIX' => $tag.':', 'CACHE_PREFIX' => $tag.':cache:', 'REDIS_QUEUE' => $tag, 'QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'redis'] as $k => $v) {
        putenv($k.'='.$v);
        $_SERVER[$k] = $_ENV[$k] = $v;
    }
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
gate(DB::getDriverName() === 'mysql' && DB::getDatabaseName() === 'portfolio_ci' && config('cache.default') === 'redis' && config('queue.default') === 'redis', 'Invalid test runtime');
if (($argv[1] ?? '') === 'dispatch') {
    $id = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT);
    gate(is_int($id) && $id > 0, 'Event ID required');
    ProcessPaymentWebhookJob::dispatch($id);
    exit(0);
}
$id = (string) Str::uuid();
DB::table('payment_intents')->insert(['id' => $id, 'merchant_id' => 'ci-redis', 'amount_minor' => 500, 'currency' => 'USD', 'status' => 'pending']);
$payload = json_encode(['event_id' => $id, 'event_type' => 'payment.captured', 'payment_intent_id' => $id, 'amount_minor' => 500, 'currency' => 'USD'], JSON_THROW_ON_ERROR);
$event = DB::table('webhook_events')->insertGetId(['provider' => 'demo', 'external_event_id' => $id, 'event_type' => 'payment.captured', 'payload' => $payload, 'payload_hash' => hash('sha256', $payload), 'processing_status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
$workers = [];
try {
    for ($i = 0; $i < 4; $i++) {
        $p = new Process([PHP_BINARY, __FILE__, 'dispatch', (string) $event], $root, null, null, 30);
        $workers[] = $p;
        $p->start();
    }
    foreach ($workers as $p) {
        if ($p->wait() !== 0) {
            throw new RuntimeException('Dispatch worker failed: '.$p->getErrorOutput());
        }
    }
    $queue = (string) config('queue.connections.redis.queue');
    $count = Queue::connection('redis')->size($queue);
    if ($count !== 1) {
        throw new RuntimeException('Expected a single unique queued job, got '.$count);
    }
    $run = function () use ($root, $queue): void {
        $p = new Process([PHP_BINARY, 'artisan', 'queue:work', 'redis', '--once', '--queue='.$queue, '--sleep=0', '--no-interaction'], $root, null, null, 60);
        $p->mustRun();
    };
    $run();
    if (Queue::connection('redis')->size($queue) !== 0 || DB::table('webhook_events')->where('id', $event)->value('processing_status') !== 'processed') {
        throw new RuntimeException('Worker did not finish the event');
    }
    $entries = DB::table('ledger_entries')->where('payment_intent_id', $id);
    if ($entries->count() !== 2 || (int) (clone $entries)->where('direction', 'debit')->sum('amount_minor') !== 500 || (int) (clone $entries)->where('direction', 'credit')->sum('amount_minor') !== 500) {
        throw new RuntimeException('Invalid balance');
    }
    ProcessPaymentWebhookJob::dispatch($event);
    if (Queue::connection('redis')->size($queue) !== 1) {
        throw new RuntimeException('Unique lock not released after success');
    }
    $run();
    if ($entries->count() !== 2 || Queue::connection('redis')->size($queue) !== 0) {
        throw new RuntimeException('Replay changed the postings or left queued work');
    }
    // A real failed worker must retain the event and record the terminal failure.
    $recoverId = (string) Str::uuid();
    $recoverBody = json_encode(['payment_intent_id' => $recoverId, 'amount_minor' => 300, 'currency' => 'USD'], JSON_THROW_ON_ERROR);
    $recoverEvent = DB::table('webhook_events')->insertGetId(['provider' => 'demo', 'external_event_id' => $recoverId, 'event_type' => 'payment.captured', 'payload' => $recoverBody, 'payload_hash' => hash('sha256', $recoverBody), 'processing_status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
    $failedBefore = DB::table('failed_jobs')->count();
    $job = new ProcessPaymentWebhookJob($recoverEvent);
    $job->tries = 1;
    dispatch($job);
    $run();
    gate(DB::table('webhook_events')->where('id', $recoverEvent)->value('processing_status') === 'failed' && DB::table('failed_jobs')->count() === $failedBefore + 1 && Queue::connection('redis')->size($queue) === 0, 'Terminal worker failure was not retained');
    gate(DB::table('ledger_entries')->where('payment_intent_id', $recoverId)->count() === 0, 'Failed event posted money');
    DB::table('payment_intents')->insert(['id' => $recoverId, 'merchant_id' => 'ci-redis', 'amount_minor' => 300, 'currency' => 'USD', 'status' => 'pending']);
    (new Process([PHP_BINARY, 'artisan', 'ledger:recover', '--failed-id='.$recoverEvent, '--no-interaction'], $root, null, null, 30))->mustRun();
    gate(Queue::connection('redis')->size($queue) === 1, 'Redrive was not queued');
    $run();
    $recovered = DB::table('ledger_entries')->where('payment_intent_id', $recoverId);
    gate(DB::table('webhook_events')->where('id', $recoverEvent)->value('processing_status') === 'processed' && $recovered->count() === 2
        && (int) (clone $recovered)->where('direction', 'debit')->sum('amount_minor') === 300
        && (int) (clone $recovered)->where('direction', 'credit')->sum('amount_minor') === 300
        && Queue::connection('redis')->size($queue) === 0, 'Redrive integrity failed');
    echo json_encode(['status' => 'PASS', 'terminal_failure_retained' => true, 'redrive_balanced' => true, 'dispatch_processes' => 4, 'unique_jobs' => $count, 'postings' => 2, 'debit_minor' => 500, 'credit_minor' => 500, 'replay_unchanged' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
} finally {
    foreach ($workers as $p) {
        if ($p->isRunning()) {
            $p->stop(1);
        }
    }
}
