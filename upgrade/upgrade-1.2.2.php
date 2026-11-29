<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.2.2: solo cambios en la página del mostrador (textos y resumen de cada pieza).
 */
function upgrade_module_1_2_2($module)
{
    return $module->getUpdater()->registerHooks();
}
