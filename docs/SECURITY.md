# Security and acceptance scope

Personal reference implementation; report findings privately to the owner. Use unique secrets, TLS, least-privileged DB access, restricted Redis access, private storage, debug disabled, and explicit rotation. Do not expose private payloads or exception logs. The successful [hosted run](https://github.com/MohebHuani/laravel-webhook-payment-ledger/actions/runs/46156357845) verifies functional contracts, Composer audit, source hygiene, and isolated service/container behavior for commit `f9e5e55e55d5ac226869ee069a9650306f9e88c3`, not a comprehensive independent penetration test.

Four independent Redis dispatch processes produced one unique queued job, two balanced postings (500 minor units each), and unchanged postings on replay. Prior local MySQL HTTP concurrency: 60 requests in five rounds; 15 duplicate webhooks rejected/ignored and 10 balanced entries.

The closure branch adds a failed-job migration and a terminal-failure/redrive test. Full crash/restart and restore drills are not yet proven.

The strict container scan gate passed on the V8 closure commit at the run date. Failed-job payloads and exception details are sensitive operational records; restrict access and define retention. No claim of OWASP certification, no production data, no public release. See [threat model](THREAT-MODEL.md), [acceptance](ACCEPTANCE.md) and [operations](OPERATIONS-RUNBOOK.md).

V8 evidence: [run 46194415474](https://github.com/MohebHuani/laravel-webhook-payment-ledger/actions/runs/46194415474), 28 November 2026. Strict Trivy exit gate passed; raw logs and successful job metadata were preserved. The individual scanner JSON is currently unavailable; results are historical, not a guarantee of current dependency security. See [V8 acceptance](ACCEPTANCE.md).
