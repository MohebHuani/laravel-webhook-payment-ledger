# Acceptance record — 2026-11-28

| Gate | Baseline result | Evidence |
|---|---|---|
| Hosted CI | PASS | [run 46156357845](https://github.com/MohebHuani/laravel-webhook-payment-ledger/actions/runs/46156357845) |
| SQLite / MySQL | PASS each | 16 tests / 83 assertions |
| SQLite app statement coverage | 178/187 (95.19%) | Clover artifact |
| Redis integration | PASS | Four independent Redis dispatch processes produced one unique queued job, two balanced postings (500 minor units each), and unchanged postings on replay. Prior local MySQL HTTP concurrency: 60 requests in five rounds; 15 duplicate webhooks rejected/ignored and 10 balanced entries. |
| Docker build, health, migrations, loopback /up, non-root runtime | PASS | CI logs |
| Locked Composer advisory audit | PASS at run date | CI logs |
| Container HIGH/CRITICAL scan | NOT RUN on baseline | Historical baseline; see V8 result below |
| New resilience acceptance | NOT RUN on baseline | The closure branch adds a failed-job migration and a terminal-failure/redrive test. Full crash/restart and restore drills are not yet proven. |
| Independent penetration assessment / real production / CD | NOT RUN | Out of verified scope |

Baseline commit: `f9e5e55e55d5ac226869ee069a9650306f9e88c3`. Branch changes are not covered by the baseline run. A subsequent green V8 run is documented below; release review remains separate. Preserve old artifacts. The owner-approved MIT license is present; publication remains conditional on rights verification. Private source only.

## V8 acceptance — 28 November 2026

- [Successful manual CI run 46194415474](https://github.com/MohebHuani/laravel-webhook-payment-ledger/actions/runs/46194415474) on exact closure commit `a2743cc52088016c8d233ef47348ac51ab5677b4`.
- SQLite: 16 tests / 83 assertions. MySQL: 16 tests / 83 assertions; total 32 tests / 166 assertions.
- Job and recorded steps succeeded: lockfile/source hygiene, SQLite, real MySQL and Redis, isolated image build and upload. Strict Trivy HIGH/CRITICAL exit gate passed for five service images at the run date. Logs contain five OS detection entries. Scanner JSON and JUnit artifacts are currently unavailable through the artifact API; raw logs and job metadata were retained privately on 1 December.
- Main contains the V8 code and subsequent MIT LICENSE addition; these results apply to the tested closure commit, not a new execution on this documentation candidate.
- No production, independent penetration assessment, fresh vulnerability guarantee or general backup/restore claim. Release remains subject to owner approval and publication checks.
