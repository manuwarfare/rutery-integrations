<?php
/**
 * Upgrade Rutery from 0.1.9 to 0.1.10.
 *
 * No database schema change is required. This release refreshes the
 * PrestaShop module metadata cache so the root logo.png is resolved again.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_1_10($module)
{
    return true;
}
