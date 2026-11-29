<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.2.3: solo cambios en la página del mostrador (ventana de cada pieza en PC y móvil).
 */
function upgrade_module_1_2_3($module)
{
    return $module->getUpdater()->registerHooks();
}
