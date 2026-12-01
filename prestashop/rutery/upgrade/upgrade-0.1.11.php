<?php
/**
 * Upgrade Rutery from 0.1.10 to 0.1.11.
 *
 * Register the presenter hook that adds a version query to the Module Manager
 * logo URL, avoiding stale cached copies of /modules/rutery/logo.png.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_1_11($module)
{
    if (
        !$module->isRegisteredInHook('actionPresentModule')
        && !$module->registerHook('actionPresentModule')
    ) {
        return false;
    }

    return true;
}
