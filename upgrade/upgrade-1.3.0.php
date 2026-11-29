<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.3.0: cuestionario web para el carnicero (tabla nueva de respuestas).
 */
function upgrade_module_1_3_0($module)
{
    JrmData::ensureSchema();

    return $module->getUpdater()->registerHooks();
}
