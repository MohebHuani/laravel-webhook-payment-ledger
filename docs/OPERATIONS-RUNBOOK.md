# Operations runbook

Provision credentials using php artisan merchant:credential <merchant>. Use ledger:reconcile and ledger:recover to inspect and redrive pending work.

Use only an isolated database and storage namespace. Inspect logs without recording credentials or raw sensitive payloads. Stop intake before recovery, back up database and storage, restore to a separate environment, and verify integrity before resuming. Redis worker recovery and restore drills are not yet verified.
