<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.1.0: precio exacto por kilo. Se recalculan las combinaciones de todos los productos por piezas.
 */
function upgrade_module_1_1_0($module)
{
    $ok = $module->getUpdater()->registerHooks();
    if (Configuration::get('JRM_FAB') === false) {
        Configuration::updateValue('JRM_FAB', '');
    }
    foreach (JrmData::getAll('product') as $p) {
        if (!JrmData::getSizes((int) $p['id_product'])) {
            continue;
        }
        try {
            JrmCatalog::syncProduct((int) $p['id_product']);
        } catch (Exception $e) {
            PrestaShopLogger::addLog('josramostrador 1.1.0: no se han podido recalcular las combinaciones del producto ' . (int) $p['id_product'] . ': ' . $e->getMessage(), 2);
        }
    }

    return $ok;
}
