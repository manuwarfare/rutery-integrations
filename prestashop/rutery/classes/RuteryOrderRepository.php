<?php
/**
 * Persistence for Rutery order links and webhook delivery deduplication.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class RuteryOrderRepository
{
    public static function installSchema()
    {
        $orders = _DB_PREFIX_ . 'rutery_order';
        $webhooks = _DB_PREFIX_ . 'rutery_webhook';

        $sqlOrders = 'CREATE TABLE IF NOT EXISTS ' . bqSQL($orders) . ' (
            id_order INT UNSIGNED NOT NULL,
            id_rutery_order INT UNSIGNED DEFAULT NULL,
            codigo_externo VARCHAR(100) NOT NULL,
            tracking_url VARCHAR(512) DEFAULT NULL,
            delivery_status VARCHAR(32) NOT NULL DEFAULT "pending",
            last_event VARCHAR(64) DEFAULT NULL,
            last_sync DATETIME DEFAULT NULL,
            last_error VARCHAR(1000) DEFAULT NULL,
            attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            cancel_requested TINYINT UNSIGNED NOT NULL DEFAULT 0,
            date_add DATETIME NOT NULL,
            date_upd DATETIME NOT NULL,
            PRIMARY KEY (id_order),
            UNIQUE KEY uniq_codigo_externo (codigo_externo),
            KEY idx_rutery_order (id_rutery_order)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        $sqlWebhooks = 'CREATE TABLE IF NOT EXISTS ' . bqSQL($webhooks) . ' (
            webhook_id VARCHAR(64) NOT NULL,
            delivery_state VARCHAR(16) NOT NULL,
            started_at DATETIME NOT NULL,
            processed_at DATETIME DEFAULT NULL,
            PRIMARY KEY (webhook_id)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        $cartContacts = 'CREATE TABLE IF NOT EXISTS ' . bqSQL(_DB_PREFIX_ . 'rutery_cart_contact') . ' (
            id_cart INT UNSIGNED NOT NULL,
            delivery_phone VARCHAR(64) NOT NULL,
            date_upd DATETIME NOT NULL,
            PRIMARY KEY (id_cart),
            KEY idx_date_upd (date_upd)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        $db = Db::getInstance();
        if (!$db->execute($sqlOrders) || !$db->execute($sqlWebhooks)) {
            return false;
        }

        // Upgrade existing installations without rebuilding or deleting order data.
        $phoneColumn = $db->getRow(
            'SHOW COLUMNS FROM ' . bqSQL($orders) . ' LIKE "delivery_phone"'
        );
        if (!$phoneColumn && !$db->execute(
            'ALTER TABLE ' . bqSQL($orders) . ' ADD delivery_phone VARCHAR(64) DEFAULT NULL AFTER codigo_externo'
        )) {
            return false;
        }

        return $db->execute($cartContacts);
    }

    public static function saveCartContactPhone($cartId, $phone)
    {
        $cartId = (int) $cartId;
        $phone = trim((string) $phone);
        if ($cartId < 1 || $phone === '') {
            return false;
        }

        $table = bqSQL(_DB_PREFIX_ . 'rutery_cart_contact');
        $now = date('Y-m-d H:i:s');

        // Abandoned checkout contact data is temporary and expires after 30 days.
        Db::getInstance()->execute(
            'DELETE FROM ' . $table . ' WHERE date_upd < DATE_SUB(NOW(), INTERVAL 30 DAY)'
        );

        return Db::getInstance()->execute(
            'INSERT INTO ' . $table . ' (id_cart, delivery_phone, date_upd)
             VALUES (' . $cartId . ', "' . pSQL($phone) . '", "' . pSQL($now) . '")
             ON DUPLICATE KEY UPDATE
                delivery_phone = VALUES(delivery_phone),
                date_upd = VALUES(date_upd)'
        );
    }

    public static function getCartContactPhone($cartId)
    {
        $value = Db::getInstance()->getValue(
            'SELECT delivery_phone FROM ' . bqSQL(_DB_PREFIX_ . 'rutery_cart_contact')
            . ' WHERE id_cart = ' . (int) $cartId
        );

        return is_string($value) ? $value : '';
    }

    public static function deleteCartContactPhone($cartId)
    {
        return Db::getInstance()->delete(
            'rutery_cart_contact',
            'id_cart = ' . (int) $cartId
        );
    }

    public static function saveDeliveryPhone($orderId, $phone)
    {
        return Db::getInstance()->update(
            'rutery_order',
            array('delivery_phone' => pSQL(trim((string) $phone)), 'date_upd' => date('Y-m-d H:i:s')),
            'id_order = ' . (int) $orderId
        );
    }

    public static function createPending($orderId, $externalCode)
    {
        $now = date('Y-m-d H:i:s');
        $table = bqSQL(_DB_PREFIX_ . 'rutery_order');
        $sql = 'INSERT INTO ' . $table . '
            (id_order, codigo_externo, delivery_status, date_add, date_upd)
            VALUES (' . (int) $orderId . ', "' . pSQL($externalCode) . '", "pending", "' . pSQL($now) . '", "' . pSQL($now) . '")
            ON DUPLICATE KEY UPDATE date_upd = VALUES(date_upd)';

        return Db::getInstance()->execute($sql);
    }

    public static function markAwaitingPayment($orderId)
    {
        $now = date('Y-m-d H:i:s');
        return Db::getInstance()->update(
            'rutery_order',
            array(
                'delivery_status' => 'awaiting_payment',
                'last_error' => null,
                'date_upd' => $now,
            ),
            'id_order = ' . (int) $orderId . ' AND (id_rutery_order IS NULL OR id_rutery_order = 0)'
        );
    }

    public static function markDispatchPending($orderId)
    {
        $now = date('Y-m-d H:i:s');
        return Db::getInstance()->update(
            'rutery_order',
            array(
                'delivery_status' => 'pending',
                'last_error' => null,
                'date_upd' => $now,
            ),
            'id_order = ' . (int) $orderId . ' AND (id_rutery_order IS NULL OR id_rutery_order = 0)'
        );
    }

    public static function getByOrderId($orderId)
    {
        return Db::getInstance()->getRow(
            'SELECT * FROM ' . bqSQL(_DB_PREFIX_ . 'rutery_order') . ' WHERE id_order = ' . (int) $orderId
        );
    }

    public static function saveCreated($orderId, array $ruteryOrder, $externalCode)
    {
        $ruteryId = isset($ruteryOrder['id']) ? (int) $ruteryOrder['id'] : 0;
        if ($ruteryId < 1) {
            throw new RuntimeException('Rutery returned an incomplete order response.');
        }

        $now = date('Y-m-d H:i:s');
        return Db::getInstance()->update(
            'rutery_order',
            array(
                'id_rutery_order' => $ruteryId,
                'tracking_url' => pSQL(isset($ruteryOrder['tracking_url']) ? (string) $ruteryOrder['tracking_url'] : ''),
                'delivery_status' => pSQL(self::mapApiStatus(isset($ruteryOrder['estatus']) ? $ruteryOrder['estatus'] : 'PENDIENTE')),
                'last_error' => null,
                'last_sync' => $now,
                'date_upd' => $now,
            ),
            'id_order = ' . (int) $orderId . ' AND codigo_externo = "' . pSQL($externalCode) . '"'
        );
    }

    public static function saveError($orderId, $message)
    {
        $now = date('Y-m-d H:i:s');
        $safeMessage = pSQL(Tools::substr((string) $message, 0, 1000));
        $table = bqSQL(_DB_PREFIX_ . 'rutery_order');

        return Db::getInstance()->execute(
            'UPDATE ' . $table . '
                SET last_error = "' . $safeMessage . '",
                    attempts = attempts + 1,
                    date_upd = "' . pSQL($now) . '"
              WHERE id_order = ' . (int) $orderId
        );
    }

    public static function markCancellationRequested($orderId)
    {
        return Db::getInstance()->update(
            'rutery_order',
            array('cancel_requested' => 1, 'date_upd' => date('Y-m-d H:i:s')),
            'id_order = ' . (int) $orderId
        );
    }

    public static function updateStatus($orderId, $status, $eventName)
    {
        $db = Db::getInstance();
        $orderId = (int) $orderId;
        $status = (string) $status;

        // Serialize concurrent webhook deliveries. Without a row lock, a late
        // order.on_way request could overwrite delivered after both requests
        // independently read the same previous state.
        if (!$db->execute('START TRANSACTION', false)) {
            $databaseError = trim((string) $db->getMsgError());
            PrestaShopLogger::addLog(
                '[Rutery] Could not start the status update transaction for PrestaShop order #' . $orderId
                . ($databaseError !== '' ? ': ' . $databaseError : '. Database returned false.'),
                3
            );
            return false;
        }

        try {
            // Db::getRow() appends LIMIT 1 after the supplied SQL. That
            // produces invalid SQL when FOR UPDATE is already at the end:
            // "... FOR UPDATE LIMIT 1". Use executeS() with the clauses in
            // MySQL/MariaDB order, and bypass query caching for this locking read.
            $rows = $db->executeS(self::buildStatusLockQuery($orderId), true, false);

            if (!is_array($rows)) {
                $databaseError = trim((string) $db->getMsgError());
                PrestaShopLogger::addLog(
                    '[Rutery] Status lock query failed for PrestaShop order #' . $orderId
                    . ($databaseError !== '' ? ': ' . $databaseError : '. Database returned false.'),
                    3
                );
                throw new RuntimeException('PrestaShop could not read the current Rutery delivery status.');
            }

            if (empty($rows[0]) || !array_key_exists('delivery_status', $rows[0])) {
                $db->execute('ROLLBACK', false);
                PrestaShopLogger::addLog(
                    '[Rutery] No local status row exists for PrestaShop order #' . $orderId . '.',
                    3
                );
                return false;
            }

            $current = $rows[0];

            $currentStatus = (string) $current['delivery_status'];
            if (self::canAdvance($currentStatus, $status)) {
                $now = date('Y-m-d H:i:s');
                $updated = $db->update(
                    'rutery_order',
                    array(
                        'delivery_status' => pSQL($status),
                        'last_event' => pSQL($eventName),
                        'last_sync' => $now,
                        'last_error' => null,
                        'date_upd' => $now,
                    ),
                    'id_order = ' . $orderId
                );
                if (!$updated) {
                    throw new RuntimeException('Could not persist Rutery delivery status.');
                }
            }

            if (!$db->execute('COMMIT', false)) {
                throw new RuntimeException('Could not commit the Rutery delivery status update.');
            }

            return true;
        } catch (Throwable $exception) {
            $db->execute('ROLLBACK', false);
            throw $exception;
        }
    }

    /**
     * Build a locking read with LIMIT before FOR UPDATE.
     *
     * Do not pass this query to Db::getRow(), because that method appends
     * another LIMIT clause after the locking clause.
     */
    public static function buildStatusLockQuery($orderId)
    {
        return 'SELECT delivery_status FROM `' . _DB_PREFIX_ . 'rutery_order`'
            . ' WHERE id_order = ' . (int) $orderId
            . ' LIMIT 1 FOR UPDATE';
    }

    public static function canAdvanceStatus($current, $incoming)
    {
        return self::canAdvance((string) $current, (string) $incoming);
    }

    public static function mapApiStatus($status)
    {
        $map = array(
            'PENDIENTE' => 'created',
            'EN_REPOSO' => 'awaiting_rider',
            'SIN_RIDER_DISPONIBLE' => 'awaiting_rider',
            'ASIGNADA' => 'assigned',
            'EN_SITIO' => 'at_pickup',
            'EN_CAMINO' => 'on_way',
            'ENTREGADA' => 'delivered',
            'CANCELADA' => 'cancelled',
        );

        $key = strtoupper(trim((string) $status));
        return isset($map[$key]) ? $map[$key] : 'unknown';
    }

    public static function mapEvent($eventName)
    {
        $map = array(
            'order.created' => 'created',
            'order.assigned' => 'assigned',
            'order.at_pickup' => 'at_pickup',
            'order.on_way' => 'on_way',
            'order.delivered' => 'delivered',
            'order.cancelled' => 'cancelled',
        );

        return isset($map[$eventName]) ? $map[$eventName] : null;
    }

    public static function labelForStatus($status)
    {
        $labels = array(
            'awaiting_payment' => 'Awaiting payment confirmation',
            'pending' => 'Waiting for Rutery',
            'created' => 'Created in Rutery',
            'awaiting_rider' => 'Waiting for rider assignment',
            'assigned' => 'Rider assigned',
            'at_pickup' => 'Rider at merchant',
            'on_way' => 'On the way to customer',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            'unknown' => 'Unknown Rutery status',
        );

        return isset($labels[$status]) ? $labels[$status] : 'Waiting for Rutery';
    }

    private static function canAdvance($current, $incoming)
    {
        $rank = array(
            'awaiting_payment' => -2,
            'pending' => -1,
            'created' => 0,
            'awaiting_rider' => 5,
            'assigned' => 10,
            'at_pickup' => 20,
            'on_way' => 30,
            'delivered' => 40,
            'cancelled' => 40,
        );

        if (!isset($rank[$incoming])) {
            return false;
        }
        if (!isset($rank[$current])) {
            return true;
        }
        if ($current === $incoming) {
            return true;
        }
        if (in_array($current, array('delivered', 'cancelled'), true)) {
            return false;
        }

        return $rank[$incoming] > $rank[$current];
    }

    public static function claimWebhook($webhookId)
    {
        $webhookId = (string) $webhookId;
        $now = date('Y-m-d H:i:s');
        $table = bqSQL(_DB_PREFIX_ . 'rutery_webhook');
        $sql = 'INSERT IGNORE INTO ' . $table . '
            (webhook_id, delivery_state, started_at)
            VALUES ("' . pSQL($webhookId) . '", "processing", "' . pSQL($now) . '")';

        Db::getInstance()->execute($sql);
        if ((int) Db::getInstance()->Affected_Rows() === 1) {
            return 'claimed';
        }

        $existing = Db::getInstance()->getRow(
            'SELECT delivery_state, started_at FROM ' . $table . '
             WHERE webhook_id = "' . pSQL($webhookId) . '"'
        );
        if (!$existing) {
            return 'busy';
        }
        if ($existing['delivery_state'] === 'done') {
            return 'duplicate';
        }

        $startedAt = strtotime($existing['started_at']);
        if ($startedAt !== false && (time() - $startedAt) > 600) {
            $db = Db::getInstance();
            $updated = $db->execute(
                'UPDATE ' . $table . '
                    SET delivery_state = "processing",
                        started_at = "' . pSQL($now) . '",
                        processed_at = NULL
                  WHERE webhook_id = "' . pSQL($webhookId) . '"
                    AND delivery_state = "processing"
                    AND started_at = "' . pSQL($existing['started_at']) . '"'
            );
            return $updated && (int) $db->Affected_Rows() === 1 ? 'claimed' : 'busy';
        }

        return 'busy';
    }

    public static function completeWebhook($webhookId)
    {
        $now = date('Y-m-d H:i:s');
        return Db::getInstance()->update(
            'rutery_webhook',
            array('delivery_state' => 'done', 'processed_at' => $now),
            'webhook_id = "' . pSQL((string) $webhookId) . '"'
        );
    }

    public static function releaseWebhook($webhookId)
    {
        return Db::getInstance()->delete('rutery_webhook', 'webhook_id = "' . pSQL((string) $webhookId) . '"');
    }

    public static function findOrderIdFromExternalCode($externalCode, $storeFingerprint)
    {
        if (!preg_match('/^PS-([a-f0-9]{12})-(\d+)$/', (string) $externalCode, $matches)) {
            return 0;
        }
        if (!hash_equals((string) $storeFingerprint, $matches[1])) {
            return 0;
        }

        return (int) $matches[2];
    }
}
