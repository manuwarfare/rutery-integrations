<?php
declare(strict_types=1);

namespace Rutery\Shopify;

final class Config
{
    private static bool $loaded = false;
    private static array $values = [];

    public static function load(): void
    {
        if (self::$loaded) return;
        self::$loaded = true;
        $file = dirname(__DIR__) . '/.env';
        if (is_file($file) && is_readable($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
                [$key, $value] = explode('=', $line, 2);
                $key = trim($key);
                $value = trim(trim($value), "\"'");
                if ($key !== '' && getenv($key) === false) self::$values[$key] = $value;
            }
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        self::load();
        $value = getenv($key);
        if ($value !== false) return (string) $value;
        return (string) (self::$values[$key] ?? $default);
    }

    public static function require(string $key): string
    {
        $value = self::get($key);
        if ($value === '') throw new \RuntimeException('Missing required configuration: ' . $key);
        return $value;
    }

    public static function baseUrl(): string
    {
        $url = rtrim(self::require('APP_BASE_URL'), '/');
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/')) {
            throw new \RuntimeException('APP_BASE_URL must be a public HTTPS origin without credentials, path, query, or fragment.');
        }
        return $url;
    }

    public static function apiVersion(): string
    {
        return self::get('SHOPIFY_API_VERSION', '2026-10');
    }

    public static function encryptionKey(): string
    {
        $hex = self::require('SHOPIFY_ENCRYPTION_KEY');
        if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
            throw new \RuntimeException('SHOPIFY_ENCRYPTION_KEY must be 64 hexadecimal characters.');
        }
        return hex2bin($hex);
    }

    public static function scopes(): string
    {
        return self::get('SHOPIFY_SCOPES', 'read_orders,write_shipping');
    }
}
