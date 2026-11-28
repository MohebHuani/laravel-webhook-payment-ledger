# Payment ledger: threat model

**Assets:** merchant credentials, provider signing keys, payment intents, replay receipts and balanced, append-only postings. Only synthetic money belongs here.

**Boundaries:** merchant bearer requests and demo-provider callbacks enter separate routes. The application is the authority for merchant identity; the queue transports an internal event ID; the database is the authority for balance. Operator commands for key issuance and recovery require trusted shell access.

| Threat | Design control | Review evidence |
|---|---|---|
| Reading another merchant's ledger | Resolve an unrevoked, unexpired token digest; scope the intent lookup to the authenticated merchant before reading entries. | MerchantBoundaryTest, CredentialLifecycleTest |
| Unsigned or altered financial fields | Accept JSON-only write bodies without query parameters. Verify provider ID, body size, timestamp and HMAC over timestamp + exact bytes; old secret accepted during explicit rotation. | LedgerTransportContractTest, WebhookSecurityTest, SignedCaptureTest |
| Reusing an idempotency key | Use unique merchant/key identity, body hash, database transaction and locked receipt. Expired keys may be reused; this is a bounded replay window. | IdempotencyIsolationTest, MerchantBoundaryTest |
| Duplicate financial effect | Provider/event identity, body conflict check, queued status, locked event and intent, exact amount/currency and two postings committed as a unit. | LedgerIntegrityTest, RecoveryTest; distinguish service-level MySQL concurrency from HTTP acceptance |
| Lost wakeup between event receipt and enqueue | Durable event plus operator redrive. A delivery receipt alone does not mean captured. | RecoverWebhookCommand, RecoveryTest |

**Residual risk:** provider credentials authorize the demo integration, not an independently authenticated real processor. Bound the previous-secret rotation window. Operators must monitor queued/failed events and reconciliation. Do not claim network exactly-once delivery, protection against database administrators, or successful distributed lock tests solely from SQLite.