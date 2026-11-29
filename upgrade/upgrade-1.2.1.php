<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.2.1: ajustes nuevos del mostrador (botones flotantes, segundos de la báscula y de la etiqueta).
 */
function upgrade_module_1_2_1($module)
{
    foreach (Josramostrador::defaults() as $k => $v) {
        if (Configuration::get($k) === false) {
            Configuration::updateValue($k, $v);
        }
    }

    return $module->getUpdater()->registerHooks();
}
