<?php

it('rejects webhooks with invalid signature or expired timestamp', function () {
    $response = $this->postJson('/api/v1/webhooks/link', [
        'event_id' => 'evt_1',
        'event_type' => 'payment.captured',
    ], [
        'X-Webhook-Timestamp' => (string) (time() - 900),
        'X-Webhook-Signature' => 'invalid',
    ]);

    $response->assertStatus(401);
});
