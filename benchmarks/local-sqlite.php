<?php

declare(strict_types=1);

use App\Domain\Payments\Services\LedgerService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

chdir(dirname(__DIR__));
require 'vendor/autoload.php';
foreach (['APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array', 'LOG_CHANNEL' => 'null'] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}
$app = require 'bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new RuntimeException('Run the benchmark without cached configuration.');
}
$app->make(ConsoleKernel::class)->bootstrap();
config(['database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => ':memory:']);
if (config('database.default') !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:' || config('cache.default') !== 'array') {
    throw new RuntimeException('Unexpected benchmark environment.');
}
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Fixture migration failed.');
}
$queries = 0;
DB::listen(function () use (&$queries) {
    $queries++;
});
$stats = [];
$sample = function (string $label, callable $fn) use (&$queries, &$stats) {
    $q = $queries;
    $t = hrtime(true);
    $result = $fn();
    $elapsed = (hrtime(true) - $t) / 1e6;
    $stats[$label]['ms'][] = $elapsed;
    $stats[$label]['queries'][] = $queries - $q;

    return $result;
};

$service = new LedgerService;
foreach (range(1, 220) as $i) {
    $id = (string) Str::uuid();
    DB::table('payment_intents')->insert(['id' => $id, 'merchant_id' => 'fixture', 'amount_minor' => 500, 'currency' => 'USD', 'status' => 'pending']);
    foreach (['capture', 'repeated_capture'] as $label) {
        $call = fn () => $service->recordCapture($id, 500, 'USD');
        $result = $i <= 20 ? $call() : $sample($label, $call);
        if (($label === 'repeated_capture') !== ($result === 'already_captured')) {
            throw new RuntimeException('Unexpected outcome');
        }
    }
}
$entry = DB::table('ledger_entries');
$integrity = ['captured' => DB::table('payment_intents')->where('status', 'captured')->count(), 'entries' => $entry->count(), 'debit_minor' => (int) (clone $entry)->where('direction', 'debit')->sum('amount_minor'), 'credit_minor' => (int) (clone $entry)->where('direction', 'credit')->sum('amount_minor'), 'reconcile_exit' => Artisan::call('ledger:reconcile')];
if ($integrity !== ['captured' => 220, 'entries' => 440, 'debit_minor' => 110000, 'credit_minor' => 110000, 'reconcile_exit' => 0]) {
    throw new RuntimeException('Ledger invariant failed');
}

$out = ['utc' => gmdate('c'), 'php' => PHP_VERSION, 'arch' => php_uname('m'), 'os' => PHP_OS_FAMILY, 'sqlite' => DB::selectOne('select sqlite_version() as v')->v, 'laravel' => $app->version(), 'concurrency' => 1, 'database' => 'SQLite :memory:', 'cache' => 'array', 'xdebug_loaded' => extension_loaded('xdebug'), 'integrity' => $integrity];
foreach ($stats as $label => $s) {
    $ms = $s['ms'];
    sort($ms);
    $n = count($ms);
    $sum = array_sum($ms);
    $out['samples'][$label] = ['n' => $n, 'p50_ms' => round($ms[(int) ceil(.50 * $n) - 1], 4), 'p95_ms' => round($ms[(int) ceil(.95 * $n) - 1], 4), 'p99_ms' => round($ms[(int) ceil(.99 * $n) - 1], 4), 'timed_s' => round($sum / 1000, 6), 'serial_ops_per_timed_second' => round(1000 * $n / $sum, 2), 'queries_min' => min($s['queries']), 'queries_max' => max($s['queries'])];
}
$out['peak_php_allocator_bytes'] = memory_get_peak_usage(true);
echo json_encode($out, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
