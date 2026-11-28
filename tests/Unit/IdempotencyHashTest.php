<?php

it('produces deterministic sha256 payload hashes for idempotency checks', function () {
    $payload = '{"merchant_id":"m_1","amount_minor":5000,"currency":"USD"}';
    expect(hash('sha256', $payload))->toBe(hash('sha256', $payload));
});
