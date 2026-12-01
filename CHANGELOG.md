# Unreleased — v1.0.0 review candidate

- The intent API reserves `(merchant_id, key)` inside a transaction, compares the exact request-body digest, and replays a successful response for a live key. The webhook separately verifies the demo-provider HMAC over the timestamp and raw JSON, deduplicates the provider event, and dispatches a posting job. Reading a ledger first verifies that its payment belongs to the caller.
- Added a reproducible local acceptance path: `benchmarks/mysql-concurrency.php` exercises the posting service, not ingress. Use only a disposable schema and follow the guards in the script. Use `php artisan list` for reconciliation and recovery commands.
- No public or production deployment is claimed.
## V8 review scope
- Added resilience acceptance gates and remediated container dependencies without relaxing HIGH/CRITICAL thresholds.
- Recorded the successful V8 hosted run 46194415474 (32 tests / 166 assertions across SQLite and MySQL).
- MIT license added after V8 merge. No v1.0.0 tag or publication yet.
