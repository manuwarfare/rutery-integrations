<?php
declare(strict_types=1);

namespace Rutery\Shopify;

use PDO;

final class ShopifyApp
{
    private PDO $db;
    private StoreRepository $stores;

    public function __construct()
    {
        $this->db = Database::connection();
        $this->stores = new StoreRepository($this->db);
    }

    public function run(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        if ($method === 'GET' && $path === '/') $this->home();
        if ($method === 'GET' && $path === '/health') $this->json(200, ['ok' => true, 'service' => 'rutery-shopify']);
        if ($method === 'GET' && $path === '/install') $this->install();
        if ($method === 'GET' && $path === '/auth/callback') $this->oauthCallback();
        if (($method === 'GET' || $method === 'POST') && $path === '/settings') $this->settings();
        if ($method === 'POST' && preg_match('#^/rates/([A-Za-z0-9_-]{30,80})$#D', $path, $m)) $this->rates($m[1]);
        if ($method === 'POST' && $path === '/webhooks/shopify') $this->shopifyWebhook();
        if ($method === 'POST' && preg_match('#^/webhooks/rutery/([A-Za-z0-9_-]{30,80})$#D', $path, $m)) $this->ruteryWebhook($m[1]);
        $this->json(404, ['error' => 'not_found']);
    }

    private function home(): never
    {
        $shop = strtolower(trim((string) ($_GET['shop'] ?? $_SESSION['shop_domain'] ?? '')));
        if (!Security::validShop($shop)) $this->json(400, ['error' => 'valid_shop_parameter_required']);
        if (isset($_SESSION['shop_domain']) && hash_equals((string) $_SESSION['shop_domain'], $shop)
            && $this->stores->findByDomain($shop) !== null) {
            header('Location: ' . Config::baseUrl() . '/settings', true, 302);
            exit;
        }
        header('Location: ' . Config::baseUrl() . '/install?shop=' . rawurlencode($shop), true, 302);
        exit;
    }

    private function install(): never
    {
        $shop = strtolower(trim((string) ($_GET['shop'] ?? '')));
        if (!Security::validShop($shop)) $this->json(400, ['error' => 'invalid_shop']);
        $state = Security::randomToken(24);
        $this->stores->putOAuthState($state, $shop);
        $params = [
            'client_id' => Config::require('SHOPIFY_API_KEY'),
            'scope' => Config::scopes(),
            'redirect_uri' => Config::baseUrl() . '/auth/callback',
            'state' => $state,
        ];
        header('Location: https://' . $shop . '/admin/oauth/authorize?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), true, 302);
        exit;
    }

    private function oauthCallback(): never
    {
        $query = $_GET;
        $shop = strtolower(trim((string) ($query['shop'] ?? '')));
        $timestamp = (int) ($query['timestamp'] ?? 0);
        if (!Security::validShop($shop) || abs(time() - $timestamp) > 300
            || !Security::verifyShopifyOAuth($query, Config::require('SHOPIFY_API_SECRET'))) {
            $this->json(401, ['error' => 'invalid_oauth_callback']);
        }

        $state = (string) ($query['state'] ?? '');
        $stateRow = $this->stores->consumeOAuthState($state);
        if (!$stateRow || !hash_equals((string) $stateRow['shop_domain'], $shop) || empty($query['code'])) {
            $this->json(403, ['error' => 'oauth_state_invalid_or_expired']);
        }

        $tokenResponse = $this->exchangeOAuthCode($shop, (string) $query['code']);
        $accessToken = (string) ($tokenResponse['access_token'] ?? '');
        if ($accessToken === '') $this->json(502, ['error' => 'shopify_token_exchange_failed']);

        $admin = new ShopifyAdminApi($shop, $accessToken);
        $shopData = $admin->graphql('{ shop { id } }');
        $shopGid = (string) ($shopData['shop']['id'] ?? '');
        if ($shopGid === '') $this->json(502, ['error' => 'shopify_shop_identity_unavailable']);

        $this->stores->saveOAuthStore($shop, $shopGid, $accessToken, (string) ($tokenResponse['scope'] ?? Config::scopes()));
        session_regenerate_id(true);
        $_SESSION['shop_domain'] = $shop;
        $_SESSION['csrf'] = Security::randomToken(24);
        header('Location: ' . Config::baseUrl() . '/settings', true, 302);
        exit;
    }

    private function exchangeOAuthCode(string $shop, string $code): array
    {
        $url = 'https://' . $shop . '/admin/oauth/access_token';
        $body = json_encode([
            'client_id' => Config::require('SHOPIFY_API_KEY'),
            'client_secret' => Config::require('SHOPIFY_API_SECRET'),
            'code' => $code,
        ], JSON_THROW_ON_ERROR);
        $response = $this->curlJson($url, $body, ['Content-Type: application/json'], 7);
        if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($response['data'])) {
            throw new \RuntimeException('Shopify OAuth token exchange failed.');
        }
        return $response['data'];
    }

    private function settings(): never
    {
        $shop = (string) ($_SESSION['shop_domain'] ?? '');
        if (!Security::validShop($shop)) $this->json(401, ['error' => 'shopify_session_required']);
        $store = $this->stores->findByDomain($shop);
        if (!$store) $this->json(404, ['error' => 'shop_installation_not_found']);
        $message = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $csrf = (string) ($_POST['csrf'] ?? '');
            if ($csrf === '' || !hash_equals((string) ($_SESSION['csrf'] ?? ''), $csrf)) $this->json(403, ['error' => 'csrf_validation_failed']);
            $apiKey = trim((string) ($_POST['rutery_api_key'] ?? ''));
            $webhookSecret = trim((string) ($_POST['rutery_webhook_secret'] ?? ''));
            if ($apiKey === '' || $webhookSecret === '') {
                $message = 'Both the Rutery API key and webhook secret are required.';
            } else {
                try {
                    $this->stores->saveMerchantCredentials($shop, $apiKey, $webhookSecret);
                    $store = $this->stores->findByDomain($shop);
                    [$savedKey] = $this->stores->ruteryCredentials($store);
                    $rutery = new RuteryApi($savedKey);
                    $rutery->request('GET', '/orders?limit=1');

                    if (empty($store['carrier_service_gid'])) {
                        $callback = Config::baseUrl() . '/rates/' . $this->stores->carrierToken($store);
                        $gid = (new ShopifyAdminApi($shop, $this->stores->accessToken($store)))
                            ->createCarrierService('Rutery Delivery', $callback);
                        $this->stores->saveCarrierService($shop, $gid);
                    }

                    $target = Config::baseUrl() . '/webhooks/rutery/' . $this->stores->ruteryToken($store);
                    $subscription = $rutery->subscribe($target);
                    if (!isset($subscription['id']) || !is_numeric($subscription['id'])) {
                        throw new \\RuntimeException('Rutery did not return a webhook subscription ID.');
                    }
                    $this->stores->saveRuterySubscription($shop, (int) $subscription['id']);
                    $message = 'Rutery is connected. The carrier service and Rutery status webhook are registered.';
                    $store = $this->stores->findByDomain($shop);
                } catch (\Throwable $e) {
                    error_log('[Rutery Shopify settings] ' . $e->getMessage());
                    $message = 'Configuration was saved, but setup is incomplete. Verify the Rutery credentials and Shopify shipping permissions, then save again.';
                }
            }
        }

        $this->html(200, $this->settingsHtml($shop, $store, $message));
    }

    private function settingsHtml(string $shop, array $store, string $message): string
    {
        $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $csrf = (string) ($_SESSION['csrf'] ?? '');
        $carrier = !empty($store['carrier_service_gid']) ? 'Registered' : 'Not registered';
        $subscription = !empty($store['rutery_subscription_id']) ? 'Registered' : 'Not registered';
        $messageHtml = $message !== '' ? '<p role="status">' . $h($message) . '</p>' : '';
        return '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Rutery Delivery settings</title><body style="font:16px system-ui;max-width:760px;margin:40px auto;padding:0 20px;color:#172033">'
            . '<h1>Rutery Delivery</h1><p>Connected Shopify store: <strong>' . $h($shop) . '</strong></p>' . $messageHtml
            . '<form method="post" action="/settings"><input type="hidden" name="csrf" value="' . $h($csrf) . '">'
            . '<p><label>Rutery API key<br><input name="rutery_api_key" type="password" autocomplete="new-password" required style="width:100%;padding:10px"></label></p>'
            . '<p><label>Rutery webhook secret<br><input name="rutery_webhook_secret" type="password" autocomplete="new-password" required style="width:100%;padding:10px"></label></p>'
            . '<button type="submit" style="padding:10px 16px">Save and connect Rutery</button></form>'
            . '<h2>Connection status</h2><p>Shopify carrier service: ' . $h($carrier) . '</p><p>Rutery webhook subscription: ' . $h($subscription) . '</p>'
            . '<h2>Next step in Shopify</h2><p>After registration, open <a href="https://' . $h($shop) . '/admin/settings/shipping">Shipping and delivery</a>. Add the Rutery calculated rate to the intended shipping profile and zones. Shopify API 2026-10 does not attach the newly created carrier service to a profile automatically.</p>'
            . '<p>Carrier-calculated rates require an eligible Shopify plan or the applicable feature add-on. If Shopify rejects carrier service creation, check plan eligibility and the app\'s shipping permissions.</p>'
            . '</body></html>';
    }

    private function rates(string $token): never
    {
        $store = $this->stores->findByCarrierToken($token);
        if (!$store) $this->json(404, ['rates' => []]);
        try {
            [$apiKey] = $this->stores->ruteryCredentials($store);
            $payload = json_decode((string) file_get_contents('php://input'), true);
            if (!is_array($payload)) $this->json(400, ['rates' => []]);
            $result = (new ShippingRateMapper())->quote($payload, new RuteryApi($apiKey));
            $this->json(200, $result);
        } catch (RuteryApiException $e) {
            error_log('[Rutery Shopify rates] ' . $e->apiCode . ': ' . $e->getMessage());
            $this->json($e->isRetryable() ? 503 : 200, ['rates' => []]);
        } catch (\Throwable $e) {
            error_log('[Rutery Shopify rates] ' . $e->getMessage());
            $this->json(503, ['rates' => []]);
        }
    }

    private function shopifyWebhook(): never
    {
        $raw = (string) file_get_contents('php://input');
        $headers = $this->headers();
        if (!Security::verifyShopifyWebhook($raw, $headers['X-Shopify-Hmac-Sha256'], Config::require('SHOPIFY_API_SECRET'))) {
            $this->json(401, ['error' => 'invalid_webhook_signature']);
        }

        $shop = strtolower($headers['X-Shopify-Shop-Domain']);
        $topic = strtolower($headers['X-Shopify-Topic']);
        $webhookId = $headers['X-Shopify-Webhook-Id'];
        if (!Security::validShop($shop) || $webhookId === '') $this->json(400, ['error' => 'missing_webhook_metadata']);

        $storeStmt = $this->db->prepare('SELECT * FROM shopify_stores WHERE shop_domain = ? LIMIT 1');
        $storeStmt->execute([$shop]);
        $store = $storeStmt->fetch() ?: null;
        if (!$store) $this->json(200, ['ok' => true, 'ignored' => true]);

        $payload = json_decode($raw, true);
        if (!is_array($payload)) $this->json(400, ['error' => 'invalid_json']);

        if ($topic === 'app/uninstalled') {
            $stmt = $this->db->prepare('UPDATE shopify_stores SET active = 0, uninstalled_at = NOW(), updated_at = NOW() WHERE id = ?');
            $stmt->execute([(int) $store['id']]);
            $this->json(200, ['ok' => true]);
        }

        if (in_array($topic, ['customers/data_request', 'customers/redact'], true)) {
            $subject = (string) ($payload['customer']['id'] ?? '');
            $stmt = $this->db->prepare('INSERT INTO shopify_privacy_requests (shop_id, topic, subject_id, status) VALUES (?, ?, ?, "action_required")');
            $stmt->execute([(int) $store['id'], $topic, $subject !== '' ? $subject : null]);
            $this->json(200, ['ok' => true, 'privacy_follow_up' => 'required']);
        }

        if ($topic === 'shop/redact') {
            $stmt = $this->db->prepare('DELETE FROM shopify_stores WHERE id = ?');
            $stmt->execute([(int) $store['id']]);
            $this->json(200, ['ok' => true]);
        }

        if (!in_array($topic, ['orders/create', 'orders/cancelled'], true)) $this->json(200, ['ok' => true, 'ignored' => true]);
        $this->stores->insertShopifyWebhook((int) $store['id'], $webhookId, $topic, SecretBox::encrypt($raw));
        $this->json(200, ['ok' => true]);
    }

    private function ruteryWebhook(string $token): never
    {
        $store = $this->stores->findByRuteryToken($token);
        if (!$store) $this->json(404, ['ok' => false]);
        [, $secret] = $this->stores->ruteryCredentials($store);
        $raw = (string) file_get_contents('php://input');
        $headers = $this->headers();
        $deliveryId = $headers['X-Webhook-ID'];
        $timestamp = $headers['X-Webhook-Timestamp'];
        $signature = $headers['X-Signature-256'];
        if (!Security::verifyRuteryWebhook($raw, $signature, $timestamp, $deliveryId, $secret)) {
            $this->json(401, ['ok' => false, 'error' => 'invalid_signature']);
        }
        if ((int) ($store['active'] ?? 0) !== 1) {
            $this->json(200, ['ok' => true, 'ignored' => true, 'reason' => 'shop_uninstalled']);
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload) || empty($payload['codigo_externo']) || empty($payload['evento'])) {
            $this->json(400, ['ok' => false, 'error' => 'invalid_payload']);
        }

        $event = (string) $payload['evento'];
        $mapping = DeliveryStatusMapper::map($event);
        if ($mapping === null) $this->json(200, ['ok' => true, 'ignored' => true]);

        $externalCode = (string) $payload['codigo_externo'];
        $expectedPrefix = 'SH-' . substr(hash('sha256', (string) $store['shop_domain']), 0, 12) . '-';
        if (!str_starts_with($externalCode, $expectedPrefix)) {
            $this->json(200, ['ok' => true, 'ignored' => true]);
        }

        $duplicate = false;
        $this->db->beginTransaction();
        try {
            $orderStmt = $this->db->prepare(
                'SELECT id FROM shopify_orders
                  WHERE shop_id = ? AND external_code = ?
                  LIMIT 1 FOR UPDATE'
            );
            $orderStmt->execute([(int) $store['id'], $externalCode]);
            $mappedOrder = $orderStmt->fetch();
            if (!$mappedOrder) {
                $this->db->rollBack();
                $this->json(503, ['ok' => false, 'error' => 'shopify_order_mapping_not_ready']);
            }

            $insert = $this->db->prepare(
                'INSERT IGNORE INTO shopify_rutery_webhooks (shop_id, rutery_webhook_id, event_name)
                 VALUES (?, ?, ?)'
            );
            $insert->execute([(int) $store['id'], (int) $deliveryId, $event]);
            if ($insert->rowCount() === 0) {
                $duplicate = true;
            } else {
                $stmt = $this->db->prepare(
                    'UPDATE shopify_orders
                        SET delivery_status = ?, delivery_status_rank = ?, delivery_updated_at = NOW()
                      WHERE id = ? AND delivery_status_rank <= ?
                        AND delivery_status NOT IN ("delivered", "cancelled")'
                );
                $stmt->execute([$mapping['key'], $mapping['rank'], (int) $mappedOrder['id'], $mapping['rank']]);
            }
            $this->db->commit();
        } catch (\\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }

        $this->json(200, $duplicate ? ['ok' => true, 'duplicate' => true] : ['ok' => true]);
    }

    private function headers(): array
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $normalized = [];
        if (is_array($headers)) foreach ($headers as $key => $value) $normalized[strtolower((string) $key)] = (string) $value;
        return [
            'X-Shopify-Hmac-Sha256' => $normalized['x-shopify-hmac-sha256'] ?? '',
            'X-Shopify-Shop-Domain' => $normalized['x-shopify-shop-domain'] ?? '',
            'X-Shopify-Topic' => $normalized['x-shopify-topic'] ?? '',
            'X-Shopify-Webhook-Id' => $normalized['x-shopify-webhook-id'] ?? '',
            'X-Webhook-ID' => $normalized['x-webhook-id'] ?? '',
            'X-Webhook-Timestamp' => $normalized['x-webhook-timestamp'] ?? '',
            'X-Signature-256' => $normalized['x-signature-256'] ?? '',
        ];
    }

    private function curlJson(string $url, string $body, array $headers, int $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) throw new \RuntimeException('HTTP transport error: ' . $error);
        return ['status' => $status, 'body' => (string) $raw, 'data' => json_decode((string) $raw, true)];
    }

    private function html(int $status, string $body): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo $body;
        exit;
    }

    private function json(int $status, array $data): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
