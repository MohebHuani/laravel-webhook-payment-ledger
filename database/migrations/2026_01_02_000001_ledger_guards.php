<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_events', function (Blueprint $t) {
            $t->char('payload_hash', 64);
        });
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new LogicException('Unsupported ledger engine');
        }
        foreach (['UPDATE', 'DELETE'] as $verb) {
            $name = 'ledger_no_'.strtolower($verb);
            $body = $driver === 'mysql' ? "FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='immutable ledger'" : "BEGIN SELECT RAISE(ABORT,'immutable ledger'); END";
            DB::unprepared("CREATE TRIGGER {$name} BEFORE {$verb} ON ledger_entries {$body}");
        }
        $body = $driver === 'mysql' ? "FOR EACH ROW BEGIN IF NEW.amount_minor <= 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='nonpositive amount'; END IF; END" : "WHEN NEW.amount_minor <= 0 BEGIN SELECT RAISE(ABORT,'nonpositive amount'); END";
        DB::unprepared("CREATE TRIGGER ledger_positive BEFORE INSERT ON ledger_entries {$body}");
    }

    public function down(): void
    {
        foreach (['ledger_no_update', 'ledger_no_delete', 'ledger_positive'] as $name) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        }
        Schema::table('webhook_events', function (Blueprint $t) {
            $t->dropColumn('payload_hash');
        });
    }
};
