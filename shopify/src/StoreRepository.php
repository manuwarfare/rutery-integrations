<?php
declare(strict_types=1);

namespace Rutery\Shopify;

use PDO;

final class StoreRepository
{
    public function __construct(private readonly PDO $db) {}

    public function saveOAuthStore(string $shop, string $shopGid, string $accessToken, string $scopes): array
    {
        $existing = $this->findAnyByDomain($shop);
        if ($existing === null) {
            $carrierToken = Security::randomToken(32);
            $ruteryToken = Security::randomToken(32);
            $stmt = $this->db->prepare(
                'INSERT INTO shopify_stores
                 (shop_domain, shop_gid, access_token_encrypted, scopes,
                  carrier_token_hash, carrier_token_encrypted, rutery_webhook_token_hash, rutery_webhook_token_encrypted,
                  active, installed_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())'
            );
            $stmt->execute([
                $shop, $shopGid, SecretBox::encrypt($accessToken), $scopes,
                Security::hashToken($carrierToken), SecretBox::encrypt($carrierToken),
                Security::hashToken($ruteryToken), SecretBox::encrypt($ruteryToken),
            ]);
        } else {
            $encryptedToken = SecretBox::encrypt($accessToken);
            if ((int) ($existing['active'] ?? 0) === 1) {
                // Reauthorization must not create a second carrier service while the
                // existing app installation and its carrier service are still active.
                $stmt = $this->db->prepare(
                    'UPDATE shopify_stores SET shop_gid = ?, access_token_encrypted = ?, scopes = ?,
                     active = 1, uninstalled_at = NULL, updated_at = NOW() WHERE shop_domain = ?'
                );
            } else {
                // A true reinstall after app/uninstalled needs a fresh carrier service.
                $stmt = $this->db->prepare(
                    'UPDATE shopify_stores SET shop_gid = ?, access_token_encrypted = ?, scopes = ?,
                     active = 1, carrier_service_gid = NULL, uninstalled_at = NULL,
                     installed_at = NOW(), updated_at = NOW() WHERE shop_domain = ?'
                );
            }
            $stmt->execute([$shopGid, $encryptedToken, $scopes, $shop]);
        }
        return $this->findByDomain($shop) ?? throw new \RuntimeException('Store could not be loaded after OAuth.');
    }

    private function findAnyByDomain(string $shop): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM shopify_stores WHERE shop_domain = ? LIMIT 1');
        $stmt->execute([$shop]);
        return $stmt->fetch() ?: null;
    }

    public function findByDomain(string $shop): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM shopify_stores WHERE shop_domain = ? AND active = 1 LIMIT 1');
        $stmt->execute([$shop]);
        return $stmt->fetch() ?: null;
    }

    public function findByCarrierToken(string $token): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM shopify_stores WHERE carrier_token_hash = ? AND active = 1 LIMIT 1');
        $stmt->execute([Security::hashToken($token)]);
        return $stmt->fetch() ?: null;
    }

    public function findByRuteryToken(string $token): ?array
    {
        // Keep inactive-store token lookups available so late Rutery retries can be
        // acknowledged without reprocessing customer or delivery data.
        $stmt = $this->db->prepare('SELECT * FROM shopify_stores WHERE rutery_webhook_token_hash = ? LIMIT 1');
        $stmt->execute([Security::hashToken($token)]);
        return $stmt->fetch() ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM shopify_stores WHERE id = ? AND active = 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function carrierToken(array $store): string
    {
        return SecretBox::decrypt((string) $store['carrier_token_encrypted']);
    }

    public function ruteryToken(array $store): string
    {
        return SecretBox::decrypt((string) $store['rutery_webhook_token_encrypted']);
    }

    public function accessToken(array $store): string
    {
        return SecretBox::decrypt((string) $store['access_token_encrypted']);
    }

    public function ruteryCredentials(array $store): array
    {
        if (empty($store['rutery_api_key_encrypted']) || empty($store['rutery_webhook_secret_encrypted'])) {
            throw new \RuntimeException('Configure the Rutery API key and webhook secret first.');
        }
        return [
            SecretBox::decrypt((string) $store['rutery_api_key_encrypted']),
            SecretBox::decrypt((string) $store['rutery_webhook_secret_encrypted']),
        ];
    }

    public function saveMerchantCredentials(string $shop, string $apiKey, string $webhookSecret): void
    {
        $stmt = $this->db->prepare(
            'UPDATE shopify_stores SET rutery_api_key_encrypted = ?, rutery_webhook_secret_encrypted = ?, updated_at = NOW()
             WHERE shop_domain = ? AND active = 1'
        );
        $stmt->execute([SecretBox::encrypt($apiKey), SecretBox::encrypt($webhookSecret), $shop]);
        if ($stmt->rowCount() < 1 && $this->findByDomain($shop) === null) {
            throw new \RuntimeException('Shop installation not found.');
        }
    }

    public function saveCarrierService(string $shop, string $carrierGid): void
    {
        $stmt = $this->db->prepare('UPDATE shopify_stores SET carrier_service_gid = ?, updated_at = NOW() WHERE shop_domain = ?');
        $stmt->execute([$carrierGid, $shop]);
    }

    public function saveRuterySubscription(string $shop, int $subscriptionId): void
    {
        $stmt = $this->db->prepare('UPDATE shopify_stores SET rutery_subscription_id = ?, updated_at = NOW() WHERE shop_domain = ?');
        $stmt->execute([$subscriptionId, $shop]);
    }

    public function consumeOAuthState(string $state): ?array
    {
        $sessionHash = Security::hashToken(session_id());
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT shop_domain FROM shopify_oauth_states WHERE state_hash = ? AND session_hash = ? AND expires_at > NOW() FOR UPDATE');
            $stmt->execute([Security::hashToken($state), $sessionHash]);
            $row = $stmt->fetch() ?: null;
            if ($row) {
                $delete = $this->db->prepare('DELETE FROM shopify_oauth_states WHERE state_hash = ?');
                $delete->execute([Security::hashToken($state)]);
            }
            $this->db->commit();
            return $row;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function putOAuthState(string $state, string $shop): void
    {
        $stmt = $this->db->prepare('INSERT INTO shopify_oauth_states (state_hash, shop_domain, session_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))');
        $stmt->execute([Security::hashToken($state), $shop, Security::hashToken(session_id())]);
    }

    public function insertShopifyWebhook(int $storeId, string $webhookId, string $topic, string $encryptedPayload): bool
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO shopify_webhook_queue (shop_id, webhook_id, topic, payload_encrypted, status, attempts, next_attempt_at, created_at)
             VALUES (?, ?, ?, ?, "queued", 0, NOW(), NOW())'
        );
        $stmt->execute([$storeId, $webhookId, $topic, $encryptedPayload]);
        return $stmt->rowCount() === 1;
    }
}
