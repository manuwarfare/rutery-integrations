<?php
define('_PS_VERSION_', 'test');

require_once dirname(__DIR__) . '/rutery/classes/RuteryPaymentPolicy.php';

function rutery_payment_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

$unpaid = (object) array('id' => 10, 'paid' => 0);
$paid = (object) array('id' => 2, 'paid' => 1);
$allowedBeforePayment = array('ps_cashondelivery');

rutery_payment_assert(
    !RuteryPaymentPolicy::shouldDispatchAtValidation('ps_wirepayment', $unpaid, $allowedBeforePayment),
    'defers bank transfer while its initial state is unpaid'
);
rutery_payment_assert(
    !RuteryPaymentPolicy::shouldDispatchAtValidation('ps_checkpayment', $unpaid, $allowedBeforePayment),
    'defers cheque payment while its initial state is unpaid'
);
rutery_payment_assert(
    RuteryPaymentPolicy::shouldDispatchAtValidation('ps_cashondelivery', $unpaid, $allowedBeforePayment),
    'allows the official PrestaShop cash-on-delivery module to dispatch before payment'
);
rutery_payment_assert(
    !RuteryPaymentPolicy::shouldDispatchAtValidation('custom_cod', $unpaid, $allowedBeforePayment),
    'does not assume an unknown custom gateway is cash on delivery'
);
rutery_payment_assert(
    RuteryPaymentPolicy::shouldDispatchAtValidation('ps_wirepayment', $paid, $allowedBeforePayment),
    'allows an order whose initial OrderState is already marked paid'
);
rutery_payment_assert(
    RuteryPaymentPolicy::isPaidStatus($paid),
    'recognizes a paid OrderState'
);
rutery_payment_assert(
    !RuteryPaymentPolicy::isPaidStatus($unpaid),
    'does not treat an unpaid OrderState as payment confirmation'
);
rutery_payment_assert(
    RuteryPaymentPolicy::normalizeModuleList('ps_cashondelivery, custom_cod; PS_WIREPAYMENT') === array(
        'ps_cashondelivery',
        'custom_cod',
        'ps_wirepayment',
    ),
    'normalizes configurable module names, separators and duplicates'
);
rutery_payment_assert(
    RuteryPaymentPolicy::normalizeModuleList('ps_cod, invalid module') === false,
    'rejects invalid module identifiers instead of partially saving them'
);
rutery_payment_assert(
    RuteryPaymentPolicy::normalizeModuleList('') === array(),
    'allows the merchant to disable all unpaid-payment exceptions'
);
rutery_payment_assert(
    RuteryPaymentPolicy::normalizeModuleList(array('ps_cashondelivery')) === false,
    'rejects non-string configuration input'
);

echo "PASS: 11 PrestaShop payment dispatch policy checks" . PHP_EOL;
