<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.3.4: "para cuántas personas da cada tamaño" en los cortes (columna nueva).
 */
function upgrade_module_1_3_4($module)
{
    JrmData::ensureSchema();

    return $module->getUpdater()->registerHooks();
}
