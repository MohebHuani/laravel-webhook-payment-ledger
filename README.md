# laravel-webhook-payment-ledger

Personal engineering reference project using Laravel 12 and PHP 8.3. Merchant-scoped payment intents, signed demo-provider capture events, transactional double-entry postings and reconciliation.

## Local development (isolated SQLite)

Install PHP 8.3 with PDO SQLite, mbstring, XML and Composer; media additionally requires GD with WebP and EXIF.

1. Run composer install --no-interaction --prefer-dist.
2. Copy .env.example to .env and run php artisan key:generate.
3. Create an empty database/database.sqlite file and set DB_DATABASE to its absolute path.
4. Run php artisan migrate against that new local database only.
5. Run php artisan serve for local development.

## Quality gates

Run vendor/bin/pest --fail-on-warning, vendor/bin/pint --test, and vendor/bin/phpstan analyse app --level=6. Local tests use SQLite and synchronous queues by default. See the release matrix for the results on each backend; local defaults do not exercise Redis or container networking.

## Operations

Provision credentials using php artisan merchant:credential <merchant>. Use ledger:reconcile and ledger:recover to inspect and redrive pending work.

See docs/openapi.yaml for the API contract and docs/OPERATIONS-RUNBOOK.md for recovery. Do not expose the development server publicly. No production deployment is claimed.
## Engineering scope

When a merchant retries a request or a provider repeats a capture, recording the same money movement twice is worse than returning a temporary error. This project keeps the merchant request identity separate from the provider event identity.

SQL owns financial correctness. The queue may redeliver; a confirmed capture and the balanced posting pair belong to one financial transaction. An acknowledgement of webhook intake is not confirmation of capture. Recovery and reconciliation are explicit commands rather than an implicit replay of every provider notification.

The local SQLite service benchmark measured 220 captures, 440 postings and three queries per capture. In the independent MySQL service test, 40 attempts across five rounds produced five captures and ten balanced entries. These figures do not measure HTTP throughput.

**Reproduce:** `benchmarks/mysql-concurrency.php` exercises the posting service, not ingress. Use only a disposable schema and follow the guards in the script. Use `php artisan list` for reconciliation and recovery commands.

Read [architecture](ARCHITECTURE.md), [decision record](docs/adr/0001-consistency-boundary.md), [OpenAPI](docs/openapi.yaml), [Postman requests](docs/postman.collection.json), [test instructions](docs/TESTING.md) and the [MIT license](LICENSE). Supply tokens in a private local Postman environment.

## Verified engineering evidence — 28 November 2026

The private hosted [CI run](https://github.com/MohebHuani/laravel-webhook-payment-ledger/actions/runs/46156357845) succeeded for commit `f9e5e55e55d5ac226869ee069a9650306f9e88c3` on Ubuntu 24.04 with PHP 8.3 / Laravel 12.74.0. SQLite and MySQL each passed 16 tests / 83 assertions; SQLite application statement coverage 178/187 (95.19%). Composer locked audit reported no known advisories at the time. Docker Compose build, migrations, loopback /up, service health and non-root application execution succeeded.

Four independent Redis dispatch processes produced one unique queued job, two balanced postings (500 minor units each), and unchanged postings on replay. Prior local MySQL HTTP concurrency: 60 requests in five rounds; 15 duplicate webhooks rejected/ignored and 10 balanced entries.

The closure branch adds a failed-job migration and a terminal-failure/redrive test. Full crash/restart and restore drills are not yet proven. See [acceptance scope](docs/ACCEPTANCE.md), [security](docs/SECURITY.md) and [deployment](docs/DEPLOYMENT.md). No production deployment, CD pipeline, independent penetration test or universal security guarantee is claimed.

## V8 verified acceptance

[Manual CI run 46194415474](https://github.com/MohebHuani/laravel-webhook-payment-ledger/actions/runs/46194415474) completed successfully on 28 November 2026 at the exact V8 commit. Each of SQLite and MySQL passed 16 tests / 83 assertions. The real Redis, isolated image build and strict Trivy HIGH/CRITICAL gates passed at the run date. See [acceptance record](docs/ACCEPTANCE.md) for evidence limitations and scope. This is a personal engineering reference, not a deployed production service.
