<?php
declare(strict_types=1);

use Rutery\Shopify\Config;
use Rutery\Shopify\ShopifyApp;

require_once __DIR__ . '/src/Config.php';
require_once __DIR__ . '/src/Security.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/StoreRepository.php';
require_once __DIR__ . '/src/ShopifyAdminApi.php';
require_once __DIR__ . '/src/RuteryApi.php';
require_once __DIR__ . '/src/PhoneNormalizer.php';
require_once __DIR__ . '/src/ShippingRateMapper.php';
require_once __DIR__ . '/src/ShopifyOrderMapper.php';
require_once __DIR__ . '/src/DeliveryStatusMapper.php';
require_once __DIR__ . '/src/ShopifyApp.php';

Config::load();
if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    // Persist a browser session before starting OAuth so the state nonce is
    // bound to the same browser that receives the callback.
    if (!isset($_SESSION['rutery_shopify_session'])) {
        $_SESSION['rutery_shopify_session'] = bin2hex(random_bytes(16));
    }
}

if (PHP_SAPI !== 'cli') {
    (new ShopifyApp())->run();
}
