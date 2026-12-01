<?php
declare(strict_types=1);

namespace Rutery\Shopify;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) return self::$pdo;
        $dsn = Config::require('DB_DSN');
        try {
            self::$pdo = new PDO($dsn, Config::get('DB_USER'), Config::get('DB_PASSWORD'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            error_log('[Rutery Shopify] Database connection failed: ' . $e->getMessage());
            throw new \RuntimeException('Application storage is temporarily unavailable.');
        }
        return self::$pdo;
    }
}
