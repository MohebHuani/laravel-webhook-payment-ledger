# Unreleased â€” engineering review candidate

- The intent API reserves `(merchant_id, key)` inside a transaction, compares the exact request-body digest, and replays a successful response for a live key. The webhook separately verifies the demo-provider HMAC over the timestamp and raw JSON, deduplicates the provider event, and dispatches a posting job. Reading a ledger first verifies that its payment belongs to the caller.
- Added a reproducible local acceptance path: `benchmarks/mysql-concurrency.php` exercises the posting service, not ingress. Use only a disposable schema and follow the guards in the script. Use `php artisan list` for reconciliation and recovery commands.
- Public deployment and hosted CI are not represented by this changelog.