<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.3.1: cuestionario del carnicero más sencillo. Solo cambian sus pantallas y el paso al Excel.
 */
function upgrade_module_1_3_1($module)
{
    JrmData::ensureSchema();

    return $module->getUpdater()->registerHooks();
}
