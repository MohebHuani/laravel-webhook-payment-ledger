<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReconcileLedgerCommand extends Command
{
    protected $signature = 'ledger:reconcile {--hours=24}';

    protected $description = 'Check posting groups and compare each capture with its immutable entries';

    public function handle(): int
    {
        return DB::transaction(function (): int {
            $stale = DB::table('payment_intents')->where('status', 'pending')->where('created_at', '<', now()->subHours(max(1, (int) $this->option('hours'))))->count();
            $groups = DB::table('ledger_entries')->select(['transaction_group_id', 'currency'])->groupBy('transaction_group_id', 'currency')
                ->havingRaw("COUNT(*) <> 2 OR COUNT(DISTINCT direction) <> 2 OR SUM(CASE WHEN direction='debit' THEN CAST(amount_minor AS DECIMAL(20,0)) ELSE -CAST(amount_minor AS DECIMAL(20,0)) END) <> 0 OR COUNT(DISTINCT payment_intent_id) <> 1");
            $broken = DB::query()->fromSub($groups, 'unbalanced')->count();
            $invalid = DB::table('payment_intents as p')->leftJoin('ledger_entries as e', 'p.id', '=', 'e.payment_intent_id')
                ->select('p.id')->groupBy('p.id', 'p.status', 'p.amount_minor', 'p.currency')
                ->havingRaw("(p.status = 'captured' AND (COUNT(e.id) <> 2 OR COUNT(DISTINCT e.transaction_group_id) <> 1 OR MIN(e.amount_minor) <> p.amount_minor OR MAX(e.amount_minor) <> p.amount_minor OR MIN(e.currency) <> p.currency OR MAX(e.currency) <> p.currency)) OR (p.status <> 'captured' AND COUNT(e.id) > 0)");
            $mismatch = DB::query()->fromSub($invalid, 'inconsistent')->count();
            $this->line("unbalanced_groups={$broken} stale_pending={$stale}");
            $this->line("inconsistent_intents={$mismatch}");

            return ($broken || $stale || $mismatch) ? self::FAILURE : self::SUCCESS;
        });
    }
}
