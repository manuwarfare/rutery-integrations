<?php
/**
 * Dispatch eligibility derived from PrestaShop order states, not payment modules.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class RuteryPaymentPolicy
{
    /**
     * True when PrestaShop marks the selected order state as paid.
     *
     * @param mixed $orderStatus
     *
     * @return bool
     */
    public static function isPaidStatus($orderStatus)
    {
        return is_object($orderStatus)
            && isset($orderStatus->paid)
            && (int) $orderStatus->paid === 1;
    }

    /**
     * Decide whether a Rutery delivery may be created for this order state.
     *
     * PrestaShop's paid flag is the source of truth for every payment provider,
     * including providers added in the future. The only standard unpaid state
     * that dispatches immediately is the native Cash on Delivery validation
     * state, because payment is collected at the destination.
     *
     * Canceled, payment-error and refunded states are always excluded, even if
     * an administrator accidentally enables their paid flag.
     *
     * @param mixed $orderStatus
     *
     * @return bool
     */
    public static function shouldDispatch($orderStatus)
    {
        if (!is_object($orderStatus) || !isset($orderStatus->id)) {
            return false;
        }

        $statusId = (int) $orderStatus->id;
        if ($statusId < 1 || self::isBlockedState($statusId)) {
            return false;
        }

        $codValidationId = self::getConfiguredStateId('PS_OS_COD_VALIDATION');
        if ($codValidationId > 0 && $statusId === $codValidationId) {
            return true;
        }

        return self::isPaidStatus($orderStatus);
    }

    /**
     * Prevent terminal payment/order states from starting a new delivery.
     *
     * @param int $statusId
     *
     * @return bool
     */
    private static function isBlockedState($statusId)
    {
        $blockedKeys = array(
            'PS_OS_CANCELED',
            'PS_OS_ERROR',
            'PS_OS_REFUND',
        );

        foreach ($blockedKeys as $key) {
            $configuredId = self::getConfiguredStateId($key);
            if ($configuredId > 0 && (int) $statusId === $configuredId) {
                return true;
            }
        }

        return false;
    }

    private static function getConfiguredStateId($key)
    {
        if (!class_exists('Configuration')) {
            return 0;
        }

        return (int) Configuration::get($key);
    }
}
