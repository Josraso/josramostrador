<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.3.3: aviso del transporte en la ficha y el mostrador, con portes gratis y barra configurables.
 */
function upgrade_module_1_3_3($module)
{
    foreach (['JRM_FREE_FROM' => '', 'JRM_FREE_BAR' => 1] as $k => $v) {
        if (Configuration::get($k) === false) {
            Configuration::updateValue($k, $v);
        }
    }

    return $module->getUpdater()->registerHooks();
}
