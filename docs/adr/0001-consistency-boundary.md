# Decision 0001: commit financial effects in SQL

Status: implemented in this personal reference application.

**Context.** When a merchant retries a request or a provider repeats a capture, recording the same money movement twice is worse than returning a temporary error. This project keeps the merchant request identity separate from the provider event identity.

**Decision.** SQL owns financial correctness. The queue may redeliver; a confirmed capture and the balanced posting pair belong to one financial transaction. An acknowledgement of webhook intake is not confirmation of capture. Recovery and reconciliation are explicit commands rather than an implicit replay of every provider notification.

**Alternative considered in this analysis.** A cache-only duplicate flag would leave financial state and request ownership in separate consistency domains.

**Verification.** `benchmarks/mysql-concurrency.php` exercises the posting service, not ingress. Use only a disposable schema and follow the guards in the script. Use `php artisan list` for reconciliation and recovery commands.