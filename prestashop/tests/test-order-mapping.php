<?php
define('_PS_VERSION_', 'test');
define('_DB_PREFIX_', 'ps_');

require_once dirname(__DIR__) . '/rutery/classes/RuteryOrderRepository.php';

function rutery_status_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

rutery_status_assert(
    RuteryOrderRepository::buildStatusLockQuery(101)
        === 'SELECT delivery_status FROM `ps_rutery_order` WHERE id_order = 101 LIMIT 1 FOR UPDATE',
    'builds a valid uncached locking-read statement with LIMIT before FOR UPDATE'
);
rutery_status_assert(
    strpos(RuteryOrderRepository::buildStatusLockQuery('101 FOR UPDATE'), 'id_order = 101 LIMIT 1 FOR UPDATE') !== false,
    'casts locking-read order IDs to integers'
);

rutery_status_assert(RuteryOrderRepository::mapApiStatus('ENTREGADA') === 'delivered', 'maps delivered API status');
rutery_status_assert(RuteryOrderRepository::mapApiStatus('CANCELADA') === 'cancelled', 'maps cancelled API status');
rutery_status_assert(RuteryOrderRepository::mapApiStatus('EN_REPOSO') === 'awaiting_rider', 'maps resting state');
rutery_status_assert(RuteryOrderRepository::mapApiStatus('SIN_RIDER_DISPONIBLE') === 'awaiting_rider', 'maps no-rider-available state');
rutery_status_assert(RuteryOrderRepository::mapApiStatus('UNEXPECTED') === 'unknown', 'does not invent unknown API statuses');
rutery_status_assert(RuteryOrderRepository::mapEvent('order.delivered') === 'delivered', 'maps dotted delivered webhook');
rutery_status_assert(RuteryOrderRepository::mapEvent('order.cancelled') === 'cancelled', 'maps dotted cancelled webhook');
rutery_status_assert(RuteryOrderRepository::mapEvent('order.delivered_extra') === null, 'rejects unknown webhook names');
rutery_status_assert(
    RuteryOrderRepository::findOrderIdFromExternalCode('PS-0123456789ab-101', '0123456789ab') === 101,
    'parses an external code belonging to this store'
);
rutery_status_assert(
    RuteryOrderRepository::findOrderIdFromExternalCode('PS-aaaaaaaaaaaa-101', '0123456789ab') === 0,
    'ignores an external code belonging to another store'
);
rutery_status_assert(
    RuteryOrderRepository::findOrderIdFromExternalCode('WC-0123456789ab-101', '0123456789ab') === 0,
    'rejects a WooCommerce external code'
);
rutery_status_assert(
    RuteryOrderRepository::canAdvanceStatus('pending', 'created'),
    'allows created event to move pending order state forward'
);
rutery_status_assert(
    RuteryOrderRepository::canAdvanceStatus('on_way', 'delivered'),
    'allows delivered to follow on-way'
);
rutery_status_assert(
    !RuteryOrderRepository::canAdvanceStatus('delivered', 'on_way'),
    'prevents a delayed on-way webhook from regressing delivered'
);
rutery_status_assert(
    !RuteryOrderRepository::canAdvanceStatus('cancelled', 'delivered'),
    'does not revive a cancelled delivery'
);
rutery_status_assert(
    RuteryOrderRepository::canAdvanceStatus('assigned', 'cancelled'),
    'allows cancellation to advance an assigned delivery'
);
rutery_status_assert(
    !RuteryOrderRepository::canAdvanceStatus('cancelled', 'assigned'),
    'prevents a delayed assignment event from reviving a cancelled delivery'
);
rutery_status_assert(
    !RuteryOrderRepository::canAdvanceStatus('delivered', 'cancelled'),
    'does not replace a completed delivery with a late cancellation'
);
rutery_status_assert(
    RuteryOrderRepository::canAdvanceStatus('assigned', 'assigned'),
    'treats a repeated assignment status as an idempotent delivery'
);


echo "PASS: 21 PrestaShop delivery status, locking-query and store-isolation checks" . PHP_EOL;
