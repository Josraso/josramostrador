<?php
/**
 * josramostrador - página del mostrador: el carnicero atiende, pesa las piezas y las echa a la bolsa (el carrito).
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosramostradorMostradorModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    /** @var array */
    protected $counter = [];

    public function init()
    {
        parent::init();
        $mode = (int) Configuration::get('JRM_COUNTER_MODE');
        $key = Josramostrador::counterKey();
        $given = (string) Tools::getValue('preview');
        if ($given !== '' && hash_equals($key, $given)) {
            $this->context->cookie->jrm_counter_preview = $key;
        }
        $isPreview = isset($this->context->cookie->jrm_counter_preview) && hash_equals($key, (string) $this->context->cookie->jrm_counter_preview);
        if ($mode !== 2 && !($mode === 1 && $isPreview)) {
            Tools::redirect($this->context->link->getPageLink('pagenotfound'));
        }
        if ($mode !== 2) {
            // La vista previa no debe salir en Google
            header('X-Robots-Tag: noindex, nofollow');
        }
    }

    /** A todo lo ancho, sin columnas laterales */
    public function getLayout()
    {
        $full = 'layouts/layout-full-width.tpl';
        try {
            if ($this->context->smarty->templateExists($full)) {
                return $full;
            }
        } catch (Exception $e) {
            // se usa la de la tienda
        }

        return parent::getLayout();
    }

    public function setMedia()
    {
        parent::setMedia();
        $this->registerStylesheet('jrm-counter', 'modules/' . $this->module->name . '/views/css/counter.css', ['media' => 'all', 'priority' => 200]);
        $this->registerJavascript('jrm-counter', 'modules/' . $this->module->name . '/views/js/counter.js', ['position' => 'bottom', 'priority' => 200]);
    }

    public function initContent()
    {
        parent::initContent();
        $this->counter = $this->module->buildCounterData();
        Media::addJsDef(['jrmCounter' => $this->counter]);
        JrmData::logStat(0, 'counter_view', '');
        $this->context->smarty->assign([
            'jrm_title' => (string) Configuration::get('JRM_COUNTER_TITLE'),
            'jrm_home' => $this->counter['homeUrl'],
            'jrm_has_items' => (bool) ($this->counter['items'] || $this->counter['packs']),
            'jrm_preview' => (int) Configuration::get('JRM_COUNTER_MODE') !== 2,
            'jrm_butcher_img' => $this->counter['butcher']['img'],
            'jrm_butcher_label' => $this->counter['butcher']['label'],
        ]);
        $this->setTemplate('module:' . $this->module->name . '/views/templates/front/mostrador.tpl');
    }

    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();
        $page['meta']['title'] = (string) Configuration::get('JRM_COUNTER_TITLE');
        $page['meta']['description'] = (string) Configuration::get('JRM_COUNTER_META');
        if ((int) Configuration::get('JRM_COUNTER_MODE') !== 2) {
            $page['meta']['robots'] = 'noindex';
        }
        $page['body_classes']['jrm-counter-page'] = true;

        return $page;
    }

    public function getBreadcrumbLinks()
    {
        $bc = parent::getBreadcrumbLinks();
        $bc['links'][] = ['title' => (string) Configuration::get('JRM_COUNTER_TITLE'), 'url' => $this->module->counterUrl(false)];

        return $bc;
    }

    public function getCanonicalURL()
    {
        return $this->module->counterUrl(false);
    }
}
