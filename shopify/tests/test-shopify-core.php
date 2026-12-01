<?php
declare(strict_types=1);

use Rutery\Shopify\DeliveryStatusMapper;
use Rutery\Shopify\PhoneNormalizer;
use Rutery\Shopify\Security;
use Rutery\Shopify\SecretBox;
use Rutery\Shopify\ShippingRateMapper;
use Rutery\Shopify\ShopifyOrderMapper;

require dirname(__DIR__) . '/bootstrap.php';

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
};

$assert(Security::validShop('rutery-demo.myshopify.com'), 'valid shop domain');
$assert(!Security::validShop('rutery-demo.myshopify.com.attacker.test'), 'reject shop-domain suffix attack');
$assert(!Security::validShop('https://rutery-demo.myshopify.com'), 'reject URL instead of shop domain');

$oauth = ['code' => 'abc123', 'shop' => 'rutery-demo.myshopify.com', 'state' => 'nonce', 'timestamp' => '1796000000'];
ksort($oauth);
$oauth['hmac'] = hash_hmac('sha256', http_build_query($oauth), 'shopify-secret');
$assert(Security::verifyShopifyOAuth($oauth, 'shopify-secret'), 'Shopify OAuth HMAC');
$badOAuth = $oauth;
$badOAuth['shop'] = 'attacker.myshopify.com';
$assert(!Security::verifyShopifyOAuth($badOAuth, 'shopify-secret'), 'reject modified OAuth query');

$raw = '{"id":123,"topic":"orders/create"}';
$shopifySignature = base64_encode(hash_hmac('sha256', $raw, 'shopify-secret', true));
$assert(Security::verifyShopifyWebhook($raw, $shopifySignature, 'shopify-secret'), 'Shopify raw-body webhook HMAC');
$assert(!Security::verifyShopifyWebhook($raw . ' ', $shopifySignature, 'shopify-secret'), 'reject modified Shopify webhook body');

$timestamp = (string) time();
$deliveryId = '12345';
$canonical = "v1\n" . $timestamp . "\n" . $deliveryId . "\n" . $raw;
$ruterySignature = 'sha256=' . hash_hmac('sha256', $canonical, 'rutery-secret');
$assert(Security::verifyRuteryWebhook($raw, $ruterySignature, $timestamp, $deliveryId, 'rutery-secret'), 'Rutery canonical webhook HMAC');
$assert(!Security::verifyRuteryWebhook($raw, $ruterySignature, (string) (time() - 301), $deliveryId, 'rutery-secret'), 'reject stale Rutery webhook');

$assert(PhoneNormalizer::normalize('04142300408', 'VE') === '+584142300408', 'Venezuela national phone');
$assert(PhoneNormalizer::normalize('+58 414 230 0408', 'VE') === '+584142300408', 'international phone is normalized');
$assert(PhoneNormalizer::normalize('0049 30 123456', 'DE') === '+4930123456', '00 international prefix');
$assert(PhoneNormalizer::normalize('04142300408', 'XX') === '', 'unsupported country is rejected safely');

$address = ShippingRateMapper::formatAddress([
    'address1' => 'El Criollito', 'city' => 'San Casimiro', 'province' => 'Aragua',
    'postal_code' => '2328', 'country' => 'Venezuela',
]);
$assert($address === 'El Criollito, San Casimiro, Aragua, 2328, Venezuela', 'Shopify rate destination address');
$assert(ShippingRateMapper::minorUnits(1.19) === 119, 'Shopify shipping price in minor units');

$order = [
    'id' => 188, 'name' => '#188',
    'shipping_lines' => [['code' => 'rutery_delivery', 'title' => 'Rutery Delivery']],
    'shipping_address' => [
        'name' => 'Test customer', 'phone' => '04142300408', 'country_code' => 'VE',
        'address1' => 'El Criollito', 'city' => 'San Casimiro', 'province' => 'Aragua',
        'zip' => '2328', 'country' => 'Venezuela',
    ],
];
$mapper = new ShopifyOrderMapper();
$assert($mapper->usesRuteryShipping($order), 'detect Rutery shipping method');
$mapped = $mapper->toRuteryPayload($order, 'rutery-demo.myshopify.com');
$assert($mapped['cliente_final_telefono'] === '+584142300408', 'mapped international customer phone');
$backupPhoneOrder = $order;
$backupPhoneOrder['shipping_address']['phone'] = 'bad national number';
$backupPhoneOrder['phone'] = '+584142300408';
$backupPhoneMapped = $mapper->toRuteryPayload($backupPhoneOrder, 'rutery-demo.myshopify.com');
$assert($backupPhoneMapped['cliente_final_telefono'] === '+584142300408', 'fallback to valid order-level phone when shipping phone is invalid');
$assert($mapped['codigo_externo'] === 'SH-' . substr(hash('sha256', 'rutery-demo.myshopify.com'), 0, 12) . '-188', 'store-scoped idempotency code');
$assert(strlen($mapped['codigo_externo']) <= 100, 'external code length limit');
$assert(!$mapper->usesRuteryShipping(['shipping_lines' => [['code' => 'manual', 'title' => 'Local pickup']]]), 'ignore other shipping methods');

$assert(DeliveryStatusMapper::map('order.delivered')['key'] === 'delivered', 'Rutery delivered event map');
$assert(DeliveryStatusMapper::shouldAdvance('assigned', 'on_way'), 'delivery state advances');
$assert(!DeliveryStatusMapper::shouldAdvance('delivered', 'cancelled'), 'terminal delivery state cannot be overwritten');

putenv('SHOPIFY_ENCRYPTION_KEY=' . str_repeat('a', 64));
$secret = 'private-test-value';
$encrypted = SecretBox::encrypt($secret);
$assert($encrypted !== $secret, 'secrets are encrypted at rest');
$assert(SecretBox::decrypt($encrypted) === $secret, 'encrypted secret round trip');

echo "Shopify core checks passed: {$checks}\n";
