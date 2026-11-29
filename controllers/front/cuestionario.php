<?php
/**
 * josramostrador - cuestionario del carnicero: preguntas paso a paso que se guardan solas en la tienda.
 * Cada carnicero entra con su enlace (token); no hace falta cuenta.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosramostradorCuestionarioModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    /** @var array|null */
    protected $survey;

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

    protected function load()
    {
        $t = (string) Tools::getValue('t');
        if (!preg_match('/^[a-f0-9]{32}$/', $t)) {
            return null;
        }
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'josramostrador_survey` WHERE `token` = \'' . pSQL($t) . '\'');

        return $row ?: null;
    }

    public function init()
    {
        parent::init();
        header('X-Robots-Tag: noindex, nofollow');
        $this->survey = $this->load();
        if (Tools::getValue('action') === 'save') {
            $this->save();
        }
        if (!$this->survey) {
            Tools::redirect($this->context->link->getPageLink('pagenotfound'));
        }
    }

    /** Guarda lo escrito. Llega entero cada vez, así el último guardado siempre es el bueno. */
    protected function save()
    {
        if (!$this->survey) {
            $this->json(['ok' => false, 'error' => 'Este enlace ya no vale. Pide uno nuevo.'], 404);
        }
        $raw = (string) Tools::getValue('data');
        if (strlen($raw) > 400000) {
            $this->json(['ok' => false, 'error' => 'Hay demasiado texto para guardar. Acorta algún consejo.']);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $this->json(['ok' => false, 'error' => 'No se ha podido leer lo que has escrito. Vuelve a intentarlo.']);
        }
        $rev = isset($data['rev']) ? (int) $data['rev'] : 0;
        $old = json_decode((string) $this->survey['data'], true);
        if (is_array($old) && isset($old['rev']) && (int) $old['rev'] > $rev) {
            // Hay algo más nuevo guardado desde otro aparato
            $this->json(['ok' => false, 'stale' => true, 'data' => $old]);
        }
        Db::getInstance()->update('josramostrador_survey', [
            'data' => pSQL(json_encode($data), true),
            'done' => !empty($data['done']) ? 1 : 0,
            'date_upd' => date('Y-m-d H:i:s'),
        ], '`id_survey` = ' . (int) $this->survey['id_survey']);
        $this->json(['ok' => true, 'rev' => $rev, 'at' => date('H:i')]);
    }

    public function initContent()
    {
        parent::initContent();
        $data = json_decode((string) $this->survey['data'], true);
        $m = $this->module;
        $this->context->smarty->assign([
            'jrm_name' => (string) $this->survey['name'],
            'jrm_css' => $m->getPathUri() . 'views/css/survey.css?v=' . $m->version,
            'jrm_js' => $m->getPathUri() . 'views/js/survey.js?v=' . $m->version,
            'jrm_boot' => json_encode([
                'data' => is_array($data) ? $data : new stdClass(),
                'save' => $this->context->link->getModuleLink($m->name, 'cuestionario', ['t' => $this->survey['token']], true),
                'methods' => array_map('trim', explode('|', (string) Configuration::get('JRM_METHODS'))),
                'shop' => (string) Configuration::get('PS_SHOP_NAME'),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ]);
        $this->setTemplate('module:' . $m->name . '/views/templates/front/cuestionario.tpl');
    }
}
