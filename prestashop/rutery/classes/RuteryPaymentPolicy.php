<?php
/**
 * Payment timing rules for creating Rutery deliveries from PrestaShop orders.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class RuteryPaymentPolicy
{
    /**
     * Normalize a comma/semicolon/whitespace-separated list of payment module names.
     *
     * @param mixed $value
     *
     * @return array|false
     */
    public static function normalizeModuleList($value)
    {
        if (!is_string($value)) {
            return false;
        }

        $parts = preg_split('/[,;\\s]+/', strtolower(trim($value)));
        if (!is_array($parts)) {
            return false;
        }

        $modules = array();
        foreach ($parts as $module) {
            $module = trim($module);
            if ($module === '') {
                continue;
            }
            if (!preg_match('/^[a-z0-9_-]+$/', $module)) {
                return false;
            }
            if (!in_array($module, $modules, true)) {
                $modules[] = $module;
            }
        }

        return $modules;
    }

    /**
     * At order creation, dispatch immediately when the supplied initial state is paid,
     * or when the payment module is explicitly allowed to dispatch before payment.
     *
     * @param string $paymentModule
     * @param mixed $initialOrderStatus
     * @param array $unpaidPaymentModules
     *
     * @return bool
     */
    public static function shouldDispatchAtValidation($paymentModule, $initialOrderStatus, array $unpaidPaymentModules)
    {
        if (self::isPaidStatus($initialOrderStatus)) {
            return true;
        }

        $paymentModule = strtolower(trim((string) $paymentModule));

        return $paymentModule !== ''
            && in_array($paymentModule, $unpaidPaymentModules, true);
    }

    /**
     * Only an OrderState marked as paid is a payment-confirmation event.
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
}
