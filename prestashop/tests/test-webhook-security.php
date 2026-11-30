<?php
define('_PS_VERSION_', 'test');

require_once dirname(__DIR__) . '/rutery/classes/RuteryWebhookSecurity.php';

function rutery_webhook_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

$secret = 'presta-test-webhook-secret';
$timestamp = (string) time();
$webhookId = '987654';
$body = '{"evento":"order.delivered","codigo_externo":"PS-0123456789ab-101"}';
$canonical = "v1\n" . $timestamp . "\n" . $webhookId . "\n" . $body;
$signature = 'sha256=' . hash_hmac('sha256', $canonical, $secret);

rutery_webhook_assert(
    RuteryWebhookSecurity::verifySignature($secret, $timestamp, $webhookId, $body, $signature),
    'accepts a valid signature over exact bytes'
);
rutery_webhook_assert(
    !RuteryWebhookSecurity::verifySignature($secret, $timestamp, $webhookId, $body . ' ', $signature),
    'rejects a modified raw body'
);
rutery_webhook_assert(
    !RuteryWebhookSecurity::verifySignature($secret, $timestamp, $webhookId, $body, $signature, (int) $timestamp + 301),
    'rejects a stale webhook timestamp'
);
rutery_webhook_assert(
    !RuteryWebhookSecurity::verifySignature('', $timestamp, $webhookId, $body, $signature),
    'rejects an empty secret'
);
rutery_webhook_assert(
    !RuteryWebhookSecurity::verifySignature($secret, 'bad', $webhookId, $body, $signature),
    'rejects malformed timestamps'
);
rutery_webhook_assert(
    !RuteryWebhookSecurity::verifySignature($secret, $timestamp, 'x-1', $body, $signature),
    'rejects malformed webhook identifiers'
);

echo "PASS: 6 PrestaShop webhook signature checks" . PHP_EOL;
