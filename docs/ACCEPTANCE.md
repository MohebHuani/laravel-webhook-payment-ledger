# Acceptance record — 2026-11-28

| Gate | Baseline result | Evidence |
|---|---|---|
| Hosted CI | PASS | [run 46156357845](https://github.com/MohebHuani/laravel-webhook-payment-ledger/actions/runs/46156357845) |
| SQLite / MySQL | PASS each | 16 tests / 83 assertions |
| SQLite app statement coverage | 178/187 (95.19%) | Clover artifact |
| Redis integration | PASS | Four independent Redis dispatch processes produced one unique queued job, two balanced postings (500 minor units each), and unchanged postings on replay. Prior local MySQL HTTP concurrency: 60 requests in five rounds; 15 duplicate webhooks rejected/ignored and 10 balanced entries. |
| Docker build, health, migrations, loopback /up, non-root runtime | PASS | CI logs |
| Locked Composer advisory audit | PASS at run date | CI logs |
| Container HIGH/CRITICAL scan | NOT RUN on baseline | Closure branch gate pending |
| New resilience acceptance | NOT RUN on baseline | The closure branch adds a failed-job migration and a terminal-failure/redrive test. Full crash/restart and restore drills are not yet proven. |
| Independent penetration assessment / real production / CD | NOT RUN | Out of verified scope |

Baseline commit: `f9e5e55e55d5ac226869ee069a9650306f9e88c3`. Branch changes are not covered by the baseline run. Require a new green run on the exact closure commit before promoting. Preserve old artifacts. MIT remains conditional on verified ownership; see license proposal. Private source only.
