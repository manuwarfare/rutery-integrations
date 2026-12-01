<?php
declare(strict_types=1);

namespace Rutery\Shopify;

final class Security
{
    public static function validShop(string $shop): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D', strtolower($shop));
    }

    public static function randomToken(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function verifyShopifyOAuth(array $query, string $secret): bool
    {
        $provided = (string) ($query['hmac'] ?? '');
        if ($provided === '' || !preg_match('/^[a-f0-9]{64}$/i', $provided)) return false;
        unset($query['hmac']);
        ksort($query, SORT_STRING);
        $expected = hash_hmac('sha256', http_build_query($query), $secret);
        return hash_equals(strtolower($expected), strtolower($provided));
    }

    public static function verifyShopifyWebhook(string $rawBody, string $provided, string $secret): bool
    {
        if ($provided === '') return false;
        $expected = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
        return hash_equals($expected, trim($provided));
    }

    public static function verifyRuteryWebhook(
        string $rawBody,
        string $signature,
        string $timestamp,
        string $deliveryId,
        string $secret
    ): bool {
        if (!preg_match('/^\d{10}$/D', $timestamp)
            || !preg_match('/^\d+$/D', $deliveryId)
            || abs(time() - (int) $timestamp) > 300
            || !preg_match('/^sha256=[a-f0-9]{64}$/iD', $signature)) {
            return false;
        }
        $canonical = "v1\n" . $timestamp . "\n" . $deliveryId . "\n" . $rawBody;
        $expected = 'sha256=' . hash_hmac('sha256', $canonical, $secret);
        return hash_equals($expected, $signature);
    }
}

final class SecretBox
{
    public static function encrypt(string $plaintext): string
    {
        $key = Config::encryptionKey();
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($ciphertext === false) throw new \RuntimeException('Secret encryption failed.');
        return base64_encode("\x01" . $nonce . $tag . $ciphertext);
    }

    public static function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 30 || $raw[0] !== "\x01") {
            throw new \RuntimeException('Encrypted value has an invalid envelope.');
        }
        $plaintext = openssl_decrypt(substr($raw, 29), 'aes-256-gcm', Config::encryptionKey(), OPENSSL_RAW_DATA, substr($raw, 1, 12), substr($raw, 13, 16));
        if ($plaintext === false) throw new \RuntimeException('Encrypted value cannot be decrypted.');
        return $plaintext;
    }
}
