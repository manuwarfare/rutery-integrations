<?php
declare(strict_types=1);

use Rutery\Shopify\Database;
use Rutery\Shopify\RuteryApi;
use Rutery\Shopify\RuteryApiException;
use Rutery\Shopify\SecretBox;
use Rutery\Shopify\ShopifyOrderMapper;
use Rutery\Shopify\StoreRepository;

require dirname(__DIR__) . '/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

$db = Database::connection();
$stores = new StoreRepository($db);
$limit = isset($argv[1]) ? max(1, min(100, (int) $argv[1])) : 20;
$processed = 0;

while ($processed < $limit) {
    $db->beginTransaction();
    try {
        $stmt = $db->query(
            "SELECT * FROM shopify_webhook_queue
             WHERE (status = 'queued' AND next_attempt_at <= NOW())
                OR (status = 'processing' AND locked_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE))
             ORDER BY id ASC LIMIT 1 FOR UPDATE SKIP LOCKED"
        );
        $job = $stmt->fetch();
        if (!$job) {
            $db->commit();
            break;
        }
        $claim = $db->prepare(
            "UPDATE shopify_webhook_queue
             SET status = 'processing', attempts = attempts + 1, locked_at = NOW()
             WHERE id = ?"
        );
        $claim->execute([(int) $job['id']]);
        $db->commit();
        $job['attempts'] = (int) $job['attempts'] + 1;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('[Rutery Shopify worker] Claim failed: ' . $e->getMessage());
        break;
    }

    $processed++;
    try {
        $store = $stores->findById((int) $job['shop_id']);
        if (!$store) throw new RuntimeException('Shop installation is inactive or no longer exists.');
        [$apiKey] = $stores->ruteryCredentials($store);
        $api = new RuteryApi($apiKey);
        $raw = SecretBox::decrypt((string) $job['payload_encrypted']);
        $payload = json_decode($raw, true);
        if (!is_array($payload)) throw new RuntimeException('Stored Shopify webhook payload is invalid.');

        if ($job['topic'] === 'orders/create') {
            $mapper = new ShopifyOrderMapper();
            if ($mapper->usesRuteryShipping($payload)) {
                $mapped = $mapper->toRuteryPayload($payload, (string) $store['shop_domain']);
                $response = $api->createOrder($mapped);
                $ruteryOrder = $response['orden'] ?? [];
                $ruteryId = (int) ($ruteryOrder['id'] ?? 0);
                if ($ruteryId < 1) throw new RuntimeException('Rutery did not return a valid order ID.');

                $stmt = $db->prepare(
                    'INSERT INTO shopify_orders
                     (shop_id, shopify_order_id, shopify_order_gid, external_code, rutery_order_id, tracking_url, delivery_status, delivery_status_rank)
                     VALUES (?, ?, ?, ?, ?, ?, "pending", 0)
                     ON DUPLICATE KEY UPDATE rutery_order_id = VALUES(rutery_order_id),
                        tracking_url = VALUES(tracking_url), last_error = NULL'
                );
                $stmt->execute([
                    (int) $store['id'],
                    (int) $payload['id'],
                    (string) ($payload['admin_graphql_api_id'] ?? ''),
                    (string) $mapped['codigo_externo'],
                    $ruteryId,
                    (string) ($ruteryOrder['tracking_url'] ?? ''),
                ]);
            }
        } elseif ($job['topic'] === 'orders/cancelled') {
            $shopOrderId = (int) ($payload['id'] ?? 0);
            $stmt = $db->prepare('SELECT id, rutery_order_id FROM shopify_orders WHERE shop_id = ? AND shopify_order_id = ? LIMIT 1');
            $stmt->execute([(int) $store['id'], $shopOrderId]);
            $link = $stmt->fetch();
            if ($link && !empty($link['rutery_order_id'])) {
                $api->cancelOrder((int) $link['rutery_order_id'], 'Shopify order cancelled by the customer or store.');
                $update = $db->prepare('UPDATE shopify_orders SET delivery_status = "cancelled", delivery_status_rank = 40, delivery_updated_at = NOW() WHERE id = ? AND delivery_status NOT IN ("delivered","cancelled")');
                $update->execute([(int) $link['id']]);
            }
        }

        $done = $db->prepare("UPDATE shopify_webhook_queue SET status = 'done', payload_encrypted = NULL, locked_at = NULL, last_error = NULL, processed_at = NOW() WHERE id = ?");
        $done->execute([(int) $job['id']]);
    } catch (Throwable $e) {
        $retryable = $e instanceof RuteryApiException && $e->isRetryable();
        $attempts = (int) $job['attempts'];
        $message = substr($e->getMessage(), 0, 480);
        if ($retryable && $attempts < 3) {
            $delay = $attempts === 1 ? 60 : 300;
            $stmt = $db->prepare(
                "UPDATE shopify_webhook_queue
                 SET status = 'queued', locked_at = NULL, last_error = ?, next_attempt_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
                 WHERE id = ?"
            );
            $stmt->execute([$message, $delay, (int) $job['id']]);
        } else {
            $stmt = $db->prepare(
                "UPDATE shopify_webhook_queue
                 SET status = 'failed', payload_encrypted = NULL, locked_at = NULL, last_error = ?, processed_at = NOW()
                 WHERE id = ?"
            );
            $stmt->execute([$message, (int) $job['id']]);
            error_log('[Rutery Shopify worker] Job ' . (int) $job['id'] . ' failed: ' . $message);
        }
    }
}

echo "Processed {$processed} Shopify webhook job(s).\n";
