# Payment intent and capture ledger

When a merchant retries a request or a provider repeats a capture, recording the same money movement twice is worse than returning a temporary error. This project keeps the merchant request identity separate from the provider event identity.

The intent API reserves `(merchant_id, key)` inside a transaction, compares the exact request-body digest, and replays a successful response for a live key. The webhook separately verifies the demo-provider HMAC over the timestamp and raw JSON, deduplicates the provider event, and dispatches a posting job. Reading a ledger first verifies that its payment belongs to the caller.

```mermaid
flowchart TD
n00["Merchant"] --> n01["Authenticated intent"] --> n02["SQL intent"]
n10["Provider"] --> n11["Signed event"] --> n12["Durable event"] --> n13["Posting job"] --> n14["Balanced ledger"]
```

## Consistency boundary

SQL owns financial correctness. The queue may redeliver; a confirmed capture and the balanced posting pair belong to one financial transaction. An acknowledgement of webhook intake is not confirmation of capture. Recovery and reconciliation are explicit commands rather than an implicit replay of every provider notification.

## Evidence and scope

The local SQLite service benchmark measured 220 captures, 440 postings and three queries per capture. In the independent MySQL service test, 40 attempts across five rounds produced five captures and ten balanced entries. These figures do not measure HTTP throughput.

`benchmarks/mysql-concurrency.php` exercises the posting service, not ingress. Use only a disposable schema and follow the guards in the script. Use `php artisan list` for reconciliation and recovery commands.
