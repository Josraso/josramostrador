<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.2.0: página del mostrador. Columnas nuevas de la vitrina, dirección limpia y ajustes por defecto (cerrada).
 */
function upgrade_module_1_2_0($module)
{
    $ok = JrmData::ensureSchema();
    $ok = $module->getUpdater()->registerHooks() && $ok;
    if (!$module->isRegisteredInHook('moduleRoutes')) {
        $ok = $module->registerHook('moduleRoutes') && $ok;
    }
    foreach (Josramostrador::defaults() as $k => $v) {
        if (Configuration::get($k) === false) {
            Configuration::updateValue($k, $v);
        }
    }
    Josramostrador::counterKey();

    return $ok;
}
