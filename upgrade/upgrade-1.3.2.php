<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.3.2: cuestionario del carnicero (tamaños y repasar una carne hecha). Solo cambian sus pantallas y el paso al Excel.
 */
function upgrade_module_1_3_2($module)
{
    JrmData::ensureSchema();

    return $module->getUpdater()->registerHooks();
}
