<?php

declare(strict_types=1);

use App\Domain\Payments\Services\LedgerService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached() || config('app.env') !== 'testing' || config('database.default') !== 'mysql' || DB::connection()->getDatabaseName() !== 'qa_ledger' || config('database.connections.mysql.host') !== '127.0.0.1') {
    throw new RuntimeException('Isolated QA database required');
}
$probe = DB::selectOne('select @@bind_address as addr, connection_id() as cid');
if ($probe->addr !== '127.0.0.1') {
    throw new RuntimeException('Loopback server required');
}
if (($argv[1] ?? '') === 'worker') {
    $id = $argv[2];
    $start = (float) $argv[3];
    while (microtime(true) < $start) {
        usleep(1000);
    }
    $t = hrtime(true);
    $result = (new LedgerService)->recordCapture($id, 15000, 'USD');
    echo json_encode(['cid' => $probe->cid, 'result' => $result, 'ms' => (hrtime(true) - $t) / 1e6], JSON_THROW_ON_ERROR);
    exit;
}
$rounds = [];
for ($round = 0; $round < 5; $round++) {
    $id = (string) Str::uuid();
    DB::table('payment_intents')->insert(['id' => $id, 'merchant_id' => 'concurrency_fixture', 'amount_minor' => 15000, 'currency' => 'USD', 'status' => 'pending']);
    $workers = [];
    try {
        $start = microtime(true) + 2;
        for ($i = 0; $i < 8; $i++) {
            $process = proc_open([PHP_BINARY, '-d', 'extension=pdo_mysql', __FILE__, 'worker', $id, (string) $start], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (! is_resource($process)) {
                throw new RuntimeException('Worker launch failed');
            }
            fclose($pipes[0]);
            $workers[] = [$process, $pipes];
        }
        $results = [];
        foreach ($workers as [$process,$pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0) {
                throw new RuntimeException('Worker failed: '.$err);
            }
            $results[] = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        }
        $entries = DB::table('ledger_entries')->where('payment_intent_id', $id)->get();
        $duplicates = count(array_filter($results, fn ($r) => $r['result'] === 'already_captured'));
        if ($duplicates !== 7 || count(array_unique(array_column($results, 'cid'))) !== 8 || $entries->count() !== 2 || (string) $entries->where('direction', 'debit')->first()->amount_minor !== '15000' || (string) $entries->where('direction', 'credit')->first()->amount_minor !== '15000' || $entries->pluck('transaction_group_id')->unique()->count() !== 1 || DB::table('payment_intents')->where('id', $id)->value('status') !== 'captured') {
            throw new RuntimeException('Concurrent invariant failed');
        }
        $rounds[] = ['round' => $round + 1, 'workers' => $results, 'duplicate_captures' => $duplicates, 'entries' => 2];
    } finally {
        foreach ($workers as [$process,$pipes]) {
            if (is_resource($process)) {
                proc_terminate($process);
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_close($process);
            }
        }
        // Retain synthetic postings: immutable ledger guards prohibit deletion.
    }
}
echo json_encode(['status' => 'PASS', 'rounds' => $rounds, 'database' => 'MySQL QA loopback', 'scope' => 'concurrent capture service; not HTTP webhook delivery'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
