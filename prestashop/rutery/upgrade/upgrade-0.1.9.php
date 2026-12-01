<?php
/**
 * Upgrade Rutery from 0.1.8 to 0.1.9.
 *
 * This release fixes the status-row locking query. No schema change is needed.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_1_9($module)
{
    return true;
}
