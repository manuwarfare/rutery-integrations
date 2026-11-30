<?php
define('_PS_VERSION_', 'test');

class Configuration
{
    private static $values = array(
        'PS_OS_CANCELED' => 6,
        'PS_OS_REFUND' => 7,
        'PS_OS_ERROR' => 8,
        'PS_OS_COD_VALIDATION' => 13,
    );

    public static function get($key)
    {
        return isset(self::$values[$key]) ? self::$values[$key] : false;
    }
}

require_once dirname(__DIR__) . '/rutery/classes/RuteryPaymentPolicy.php';

function rutery_payment_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

function rutery_state($id, $paid)
{
    return (object) array('id' => $id, 'paid' => $paid);
}

$awaitingWire = rutery_state(10, 0);
$awaitingCheque = rutery_state(1, 0);
$codValidation = rutery_state(13, 0);
$paymentAccepted = rutery_state(2, 1);
$remotePaymentAccepted = rutery_state(11, 1);
$customProviderPaidState = rutery_state(99, 1);
$authorizedNotCaptured = rutery_state(20, 0);
$authorizationVoided = rutery_state(21, 0);
$partialPayment = rutery_state(22, 0);
$partialRefund = rutery_state(23, 0);
$backorderPaid = rutery_state(9, 1);
$backorderUnpaid = rutery_state(12, 0);
$canceled = rutery_state(6, 1);
$paymentError = rutery_state(8, 1);
$refunded = rutery_state(7, 1);

rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($awaitingWire), 'waits while bank transfer is unpaid');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($awaitingCheque), 'waits while cheque payment is unpaid');
rutery_payment_assert(RuteryPaymentPolicy::shouldDispatch($codValidation), 'dispatches for native COD validation state');
rutery_payment_assert(RuteryPaymentPolicy::shouldDispatch($paymentAccepted), 'dispatches for any state marked paid');
rutery_payment_assert(RuteryPaymentPolicy::shouldDispatch($remotePaymentAccepted), 'dispatches for remote payment accepted when marked paid');
rutery_payment_assert(RuteryPaymentPolicy::shouldDispatch($customProviderPaidState), 'dispatches for a custom or future provider state when marked paid');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($authorizedNotCaptured), 'waits for authorization until capture');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($authorizationVoided), 'does not dispatch a voided authorization');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($partialPayment), 'does not dispatch an unpaid partial payment');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($partialRefund), 'does not create a delivery from an unpaid partial-refund state');
rutery_payment_assert(RuteryPaymentPolicy::shouldDispatch($backorderPaid), 'dispatches a paid backorder');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($backorderUnpaid), 'waits for an unpaid backorder');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($canceled), 'never dispatches a canceled order');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($paymentError), 'never dispatches an order in payment error');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch($refunded), 'never dispatches a refunded order');
rutery_payment_assert(!RuteryPaymentPolicy::shouldDispatch(null), 'fails closed without an order state');

echo "PASS: 16 PrestaShop order-state dispatch policy checks" . PHP_EOL;
