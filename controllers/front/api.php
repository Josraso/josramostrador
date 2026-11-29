<?php
/**
 * josramostrador - peticiones de la ficha y del mostrador: portes, envasado al vacío, bolsa y estadísticas.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosramostradorApiModuleFrontController extends ModuleFrontController
{
    public $ajax = true;
    public $ssl = true;

    protected function json(array $data, $code = 200)
    {
        if ($code !== 200) {
            http_response_code($code);
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data);
        exit;
    }

    public function initContent()
    {
        // Sin plantilla: solo JSON
    }

    public function postProcess()
    {
        if (Tools::getValue('token') !== Tools::getToken(false)) {
            $this->json(['ok' => false, 'error' => 'La página ha caducado. Recárgala e inténtalo de nuevo.'], 403);
        }
        $action = Tools::getValue('action');
        try {
            switch ($action) {
                case 'ship':
                    $this->ship();
                    break;
                case 'vacuum':
                    $this->vacuum();
                    break;
                case 'cart':
                    $this->json(['ok' => true, 'cart' => $this->module->counterCart()]);
                    break;
                case 'remove':
                    $this->remove();
                    break;
                case 'stat':
                    JrmData::logStat((int) Tools::getValue('id_product'), (string) Tools::getValue('event'), (string) Tools::getValue('label'));
                    $this->json(['ok' => true]);
                    break;
                default:
                    $this->json(['ok' => false, 'error' => 'Acción desconocida.'], 400);
            }
        } catch (Exception $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    protected function ship()
    {
        $idCountry = (int) Configuration::get('JRM_ID_COUNTRY') ?: (int) Configuration::get('PS_COUNTRY_DEFAULT');
        $idState = (int) Tools::getValue('id_state');
        $add = [];
        $idProduct = (int) Tools::getValue('id_product');
        $qty = max(0, min(999, (int) Tools::getValue('qty')));
        if ($idProduct && $qty) {
            $add[] = [$idProduct, (int) Tools::getValue('ipa'), $qty];
            if ((int) Tools::getValue('vac') && ($vacId = JrmCatalog::vacuumProductId(false))) {
                $add[] = [$vacId, 0, $qty];
            }
        }
        $res = JrmCatalog::shippingEstimate($idCountry, $idState, $add);
        $res['ok'] = true;
        if (!$res['carriers']) {
            $res['ok'] = false;
            $res['error'] = 'Ahora mismo no hay transportista para ese destino o ese peso. Pregúntanos y lo vemos.';
        }
        $this->json($res);
    }

    /** Quita una línea de la bolsa del mostrador; el envasado al vacío de esas piezas se ajusta solo */
    protected function remove()
    {
        $cart = $this->context->cart;
        if (!$cart || !Validate::isLoadedObject($cart)) {
            $this->json(['ok' => false, 'error' => 'No encontramos tu carrito. Recarga la página.']);
        }
        $idProduct = (int) Tools::getValue('id_product');
        $ipa = (int) Tools::getValue('ipa');
        if (!$idProduct || $idProduct === JrmCatalog::vacuumProductId(false)) {
            $this->json(['ok' => false, 'error' => 'El envasado se quita solo al quitar sus piezas.']);
        }
        $cart->deleteProduct($idProduct, $ipa);
        JrmCatalog::syncVacuum($cart, true);
        $this->json(['ok' => true, 'cart' => $this->module->counterCart()]);
    }

    protected function vacuum()
    {
        $cart = $this->context->cart;
        if (!$cart || !Validate::isLoadedObject($cart)) {
            $this->json(['ok' => false, 'error' => 'No encontramos tu carrito. Recarga la página e inténtalo de nuevo.']);
        }
        $idProduct = (int) Tools::getValue('id_product');
        $ipa = (int) Tools::getValue('ipa');
        $qty = max(1, min(999, (int) Tools::getValue('qty')));
        JrmCatalog::vacuumProductId(true);
        JrmCatalog::addVacuum($cart, $idProduct, $ipa, $qty);
        $this->json(['ok' => true]);
    }
}
