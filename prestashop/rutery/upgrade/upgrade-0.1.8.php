<?php
/**
 * Upgrade Rutery from 0.1.7 to 0.1.8.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_1_8($module)
{
    require_once dirname(__FILE__) . '/../classes/RuteryOrderRepository.php';

    if (!RuteryOrderRepository::installSchema()) {
        return false;
    }

    $hooks = array(
        'actionValidateStepComplete',
        'displayCarrierExtraContent',
        'actionFrontControllerSetMedia',
    );

    foreach ($hooks as $hook) {
        if (
            !$module->isRegisteredInHook($hook)
            && !$module->registerHook($hook)
        ) {
            return false;
        }
    }

    return true;
}
