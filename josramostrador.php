<?php
/**
 * josramostrador - Venta por piezas con asistente de mostrador.
 *
 * El cliente elige tamaño de pieza y número de piezas (precio cerrado), cómo se envasa,
 * calcula los portes a su provincia y cuánto pedir para los que son.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/JosramostradorUpdater.php';
require_once dirname(__FILE__) . '/classes/JrmData.php';
require_once dirname(__FILE__) . '/classes/JrmCatalog.php';
require_once dirname(__FILE__) . '/classes/JrmXlsx.php';
require_once dirname(__FILE__) . '/classes/JrmExcel.php';

class Josramostrador extends Module
{
    protected static $mounted = false;

    public function __construct()
    {
        $this->name = 'josramostrador';
        $this->tab = 'front_office_features';
        $this->version = '1.3.4';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = $this->l('Mostrador por piezas');
        $this->description = $this->l('Venta por piezas con precio cerrado: tamaño y número de piezas, envasado, portes a la provincia, calculadora por comensales y asistente de mostrador.');
        $this->confirmUninstall = $this->l('Se borrará la configuración de cortes, productos, packs y preguntas. Las combinaciones y los packs creados en la tienda se quedan. ¿Seguro?');
    }

    /** Valores por defecto de los ajustes */
    public static function defaults()
    {
        return [
            'JRM_ASSISTANT_NAME' => 'Tu carnicero',
            'JRM_ASK_LABEL' => 'Pregúntale al carnicero',
            'JRM_GREETING' => '¡Hola! Soy tu carnicero. ¿Para cuántos sois?',
            'JRM_VACUUM_PRICE' => 1.5,
            'JRM_CHILD_FACTOR' => 0.6,
            'JRM_TOLERANCE' => 10,
            'JRM_SHIP_NOTICE' => '',
            'JRM_FREE_FROM' => '',
            'JRM_FREE_BAR' => 1,
            'JRM_PHONES' => '',
            'JRM_SHOW_SHIPPING' => 1,
            'JRM_SHOW_CALC' => 1,
            'JRM_SHOW_ASSISTANT' => 1,
            'JRM_HIDE_NATIVE' => 1,
            'JRM_FAB' => '',
            'JRM_INITIAL_STOCK' => 100,
            'JRM_METHODS' => 'A la brasa|A la plancha|En sartén|Al horno',
            'JRM_PACKS_TITLE' => 'Packs del carnicero',
            'JRM_ID_COUNTRY' => (int) Configuration::get('PS_COUNTRY_DEFAULT'),
            'JRM_DEFAULT_TAX' => self::guessTaxGroup(),
            'JRM_COUNTER_MODE' => 0,
            'JRM_COUNTER_SLUG' => 'mostrador',
            'JRM_COUNTER_TITLE' => 'El mostrador',
            'JRM_COUNTER_META' => 'Pide como en la carnicería: elige la pieza, te la pesamos y a la bolsa.',
            'JRM_COUNTER_NAME' => '',
            'JRM_COUNTER_ASK' => '¿Qué te pongo hoy?',
            'JRM_COUNTER_IMG' => '',
            'JRM_COUNTER_HIDE_FLOATS' => 1,
            'JRM_COUNTER_WEIGH' => 1.5,
            'JRM_COUNTER_TICKET' => 2.5,
        ];
    }

    protected static function guessTaxGroup()
    {
        return (int) Db::getInstance()->getValue('SELECT `id_tax_rules_group` FROM `' . _DB_PREFIX_ . 'product`
            WHERE `id_tax_rules_group` > 0 GROUP BY `id_tax_rules_group` ORDER BY COUNT(*) DESC');
    }

    public function getUpdater()
    {
        return new JosramostradorUpdater($this);
    }

    protected function frontHooks()
    {
        return ['actionFrontControllerSetMedia', 'displayProductAdditionalInfo', 'displayJosraMostrador', 'actionCartSave', 'displayAdminProductsExtra', 'moduleRoutes'];
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }
        if (!JrmData::ensureSchema()) {
            $this->_errors[] = 'No se han podido crear las tablas del módulo. Revisa que el usuario de la base de datos pueda crear tablas.';

            return false;
        }
        JrmData::seedButcher();
        foreach (self::defaults() as $k => $v) {
            if (Configuration::get($k) === false) {
                Configuration::updateValue($k, $v);
            }
        }
        foreach (array_merge($this->frontHooks(), $this->getUpdater()->getHooks()) as $hook) {
            if (!$this->registerHook($hook)) {
                $this->_errors[] = 'No se ha podido enganchar el módulo al hook ' . $hook . '.';

                return false;
            }
        }

        return true;
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();
        foreach (array_keys(self::defaults()) as $k) {
            Configuration::deleteByName($k);
        }
        $this->dropPending();
        $dir = self::counterImgDir(false);
        if ($dir && is_dir($dir)) {
            foreach ((array) glob($dir . '*') as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($dir);
        }
        foreach (['JRM_ID_ATTR_GROUP', 'JRM_ID_VACUUM_PRODUCT', 'JRM_COUNTER_KEY'] as $k) {
            Configuration::deleteByName($k);
        }
        Configuration::deleteByName('JOSRAMOSTRADOR_UPD_TS');
        Configuration::deleteByName('JOSRAMOSTRADOR_UPD_INFO');
        Configuration::deleteByName('JOSRAMOSTRADOR_UPD_SU');
        Configuration::deleteByName('JOSRAMOSTRADOR_UPD_LT');
        JrmData::dropSchema();

        return parent::uninstall();
    }

    /** Aviso al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /* =====================================================================
     * Configuración
     * ===================================================================== */

    protected function h($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    public function adminUrl(array $params = [])
    {
        $url = Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_)
            . '/index.php?controller=AdminModules&configure=' . $this->name . '&token=' . Tools::getAdminTokenLite('AdminModules');
        foreach ($params as $k => $v) {
            $url .= '&' . rawurlencode($k) . '=' . rawurlencode((string) $v);
        }

        return $url;
    }

    protected function tabs()
    {
        return [
            'ajustes' => 'Ajustes',
            'profile' => 'Cortes',
            'occasion' => 'Ocasiones',
            'product' => 'Productos',
            'pack' => 'Packs',
            'faq' => 'Preguntas',
            'mostrador' => 'Mostrador',
            'cuestionario' => 'Cuestionario',
            'excel' => 'Excel',
            'stats' => 'Estadísticas',
        ];
    }

    public function getContent()
    {
        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        // Si se subieron los archivos por FTP sin reinstalar
        JrmData::ensureSchema();
        foreach ($this->frontHooks() as $hook) {
            if (!$this->isRegisteredInHook($hook)) {
                $this->registerHook($hook);
            }
        }
        foreach (self::defaults() as $k => $v) {
            if (Configuration::get($k) === false) {
                Configuration::updateValue($k, $v);
            }
        }

        $tab = Tools::getValue('jrm_tab', 'ajustes');
        if (!isset($this->tabs()[$tab])) {
            $tab = 'ajustes';
        }

        // Descarga del Excel antes de pintar nada
        if (Tools::getValue('jrm_export')) {
            try {
                $file = JrmExcel::export();
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="cuestionario-josramostrador.xlsx"');
                header('Content-Length: ' . filesize($file));
                readfile($file);
                @unlink($file);
                exit;
            } catch (Exception $e) {
                $output .= $this->displayError('No se ha podido crear el Excel: ' . $e->getMessage());
            }
        }

        // Excel de un cuestionario web
        if ($tab === 'cuestionario' && Tools::getValue('jrm_survey_xlsx')) {
            $output .= $this->downloadSurvey((int) Tools::getValue('jrm_survey_xlsx'));
        }

        $output .= $this->processActions($tab);
        $body = $this->renderNav($tab) . $this->renderTab($tab);

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $body
            : $output . $body . $panel;
    }

    protected function renderNav($current)
    {
        $html = '<ul class="nav nav-tabs" style="margin-bottom:15px">';
        foreach ($this->tabs() as $k => $label) {
            $html .= '<li class="nav-item' . ($k === $current ? ' active' : '') . '"><a class="nav-link' . ($k === $current ? ' active' : '') . '" href="' . $this->h($this->adminUrl(['jrm_tab' => $k])) . '">' . $this->h($label) . '</a></li>';
        }

        return $html . '</ul>';
    }

    protected function renderTab($tab)
    {
        if ($tab === 'ajustes') {
            return $this->renderSettings();
        }
        if ($tab === 'excel') {
            return $this->renderExcel();
        }
        if ($tab === 'stats') {
            return $this->renderStats();
        }
        if ($tab === 'mostrador') {
            return $this->renderCounter();
        }
        if ($tab === 'cuestionario') {
            return $this->previewHtml ?: $this->renderSurveys();
        }
        $id = (int) Tools::getValue('jrm_id');
        if (Tools::getValue('jrm_edit') || (Tools::isSubmit('submitJrmEntity') && !empty($this->keepForm))) {
            return $this->renderEntityForm($tab, $id);
        }

        return $this->renderEntityList($tab);
    }

    /** Se queda en el formulario si al guardar hubo un error */
    protected $keepForm = false;

    protected function processActions($tab)
    {
        $out = '';
        try {
            if (Tools::isSubmit('submitJrmSettings')) {
                $out .= $this->processSettings();
            } elseif (Tools::isSubmit('submitJrmEntity') && isset(JrmData::entities()[$tab])) {
                $out .= $this->processEntitySave($tab);
            } elseif (Tools::getValue('jrm_delete') && isset(JrmData::entities()[$tab])) {
                $out .= $this->processEntityDelete($tab, (int) Tools::getValue('jrm_id'));
            } elseif ($tab === 'product' && Tools::getValue('jrm_gen')) {
                $out .= $this->processGenerate((int) Tools::getValue('jrm_gen'));
            } elseif ($tab === 'product' && Tools::getValue('jrm_gen_all')) {
                foreach (JrmData::getAll('product') as $p) {
                    $out .= $this->processGenerate((int) $p['id_product']);
                }
            } elseif ($tab === 'pack' && Tools::getValue('jrm_pack_sync')) {
                $out .= $this->processPackSync((int) Tools::getValue('jrm_pack_sync'));
            } elseif ($tab === 'pack' && Tools::getValue('jrm_pack_pending')) {
                $n = 0;
                foreach (JrmData::getAll('pack') as $p) {
                    if (!(int) $p['id_product_pack'] || !Validate::isLoadedObject(new Product((int) $p['id_product_pack']))) {
                        $out .= $this->processPackSync((int) $p['id_jrm_pack']);
                        ++$n;
                    }
                }
                if (!$n) {
                    $out .= $this->displayConfirmation('No había packs pendientes de crear.');
                }
            } elseif ($tab === 'excel' && Tools::isSubmit('submitJrmImport')) {
                $out .= $this->processUpload();
            } elseif ($tab === 'excel' && Tools::isSubmit('submitJrmImportConfirm')) {
                $out .= $this->processImport();
            } elseif ($tab === 'excel' && Tools::getValue('jrm_import_cancel')) {
                $this->dropPending();
                $out .= $this->displayConfirmation('Importación cancelada. No se ha cambiado nada.');
            } elseif ($tab === 'mostrador' && Tools::isSubmit('submitJrmCounter')) {
                $out .= $this->processCounter();
            } elseif ($tab === 'mostrador' && Tools::getValue('jrm_counter_newkey')) {
                Configuration::updateValue('JRM_COUNTER_KEY', Tools::passwdGen(16));
                $out .= $this->displayConfirmation('Enlace de vista previa cambiado. El anterior ya no sirve.');
            } elseif ($tab === 'cuestionario' && Tools::isSubmit('submitJrmSurvey')) {
                $out .= $this->processSurveyCreate();
            } elseif ($tab === 'cuestionario' && Tools::getValue('jrm_survey_del')) {
                Db::getInstance()->delete('josramostrador_survey', '`id_survey` = ' . (int) Tools::getValue('jrm_survey_del'));
                $out .= $this->displayConfirmation('Cuestionario borrado. Su enlace ya no sirve.');
            } elseif ($tab === 'cuestionario' && Tools::getValue('jrm_survey_import')) {
                $out .= $this->processSurveyImport((int) Tools::getValue('jrm_survey_import'));
            } elseif ($tab === 'stats' && Tools::getValue('jrm_stats_clear')) {
                Db::getInstance()->execute('TRUNCATE TABLE `' . _DB_PREFIX_ . 'josramostrador_stat`');
                $out .= $this->displayConfirmation('Estadísticas borradas.');
            }
        } catch (Exception $e) {
            $out .= $this->displayError($e->getMessage());
        }

        return $out;
    }

    /* ---------------- Ajustes ---------------- */

    protected function settingsFields()
    {
        $switch = function ($name, $label, $desc = '') {
            return ['type' => 'switch', 'name' => $name, 'label' => $label, 'desc' => $desc, 'is_bool' => true,
                'values' => [['id' => $name . '_on', 'value' => 1, 'label' => 'Sí'], ['id' => $name . '_off', 'value' => 0, 'label' => 'No']], ];
        };
        $taxes = [['id' => 0, 'name' => 'Sin IVA']];
        foreach (TaxRulesGroup::getTaxRulesGroups(true) as $t) {
            $taxes[] = ['id' => (int) $t['id_tax_rules_group'], 'name' => $t['name']];
        }
        $countries = [];
        foreach (Country::getCountries((int) $this->context->language->id, true) as $c) {
            $countries[] = ['id' => (int) $c['id_country'], 'name' => $c['name']];
        }

        return [
            ['legend' => 'Asistente', 'fields' => [
                ['type' => 'text', 'name' => 'JRM_ASSISTANT_NAME', 'label' => 'Nombre del asistente', 'desc' => 'Sale en la cabecera del chat: "Tu carnicero", "Pepe"...'],
                ['type' => 'text', 'name' => 'JRM_ASK_LABEL', 'label' => 'Texto del botón', 'desc' => 'Ej: Pregúntale al carnicero'],
                ['type' => 'text', 'name' => 'JRM_GREETING', 'label' => 'Saludo', 'desc' => 'Primera frase del asistente. Termina preguntando para cuántos son.'],
                ['type' => 'text', 'name' => 'JRM_PHONES', 'label' => 'Teléfono o WhatsApp', 'desc' => 'Lo ofrece el asistente cuando no tiene la respuesta.'],
                ['type' => 'text', 'name' => 'JRM_METHODS', 'label' => 'Formas de preparar', 'desc' => 'Cuatro textos separados por |, en el orden de los consejos de cada corte (brasa, plancha, sartén, horno).'],
                $switch('JRM_SHOW_ASSISTANT', 'Mostrar el asistente'),
                ['type' => 'select', 'name' => 'JRM_FAB', 'label' => 'Botón flotante del asistente', 'desc' => 'Por defecto el asistente se abre arriba, dentro de la ficha, para no cruzarse con WhatsApp u otros botones flotantes.',
                    'options' => ['query' => [['id' => '', 'name' => 'Sin botón flotante (arriba, en la ficha)'], ['id' => 'right', 'name' => 'Flotante abajo a la derecha'], ['id' => 'left', 'name' => 'Flotante abajo a la izquierda']], 'id' => 'id', 'name' => 'name'], ],
                $switch('JRM_SHOW_CALC', 'Mostrar la calculadora de comensales'),
                ['type' => 'text', 'name' => 'JRM_CHILD_FACTOR', 'label' => 'Un niño come como (de un adulto)', 'class' => 'fixed-width-sm', 'desc' => '0,6 = un 60 %.'],
            ]],
            ['legend' => 'Ficha y envasado', 'fields' => [
                ['type' => 'text', 'name' => 'JRM_VACUUM_PRICE', 'label' => 'Envasado al vacío (€ por pieza, IVA incluido)', 'class' => 'fixed-width-sm', 'desc' => 'Mismo precio para todo. Se cobra como una línea aparte del pedido.'],
                ['type' => 'select', 'name' => 'JRM_DEFAULT_TAX', 'label' => 'IVA del envasado y de los productos nuevos', 'options' => ['query' => $taxes, 'id' => 'id', 'name' => 'name']],
                ['type' => 'text', 'name' => 'JRM_TOLERANCE', 'label' => 'Tolerancia de peso que se anuncia (± %)', 'class' => 'fixed-width-sm', 'desc' => 'Solo informativo: "cada pieza pesa entre X e Y". El precio es cerrado.'],
                ['type' => 'text', 'name' => 'JRM_PACKS_TITLE', 'label' => 'Título de los packs en la ficha'],
                ['type' => 'text', 'name' => 'JRM_INITIAL_STOCK', 'label' => 'Stock inicial de cada tamaño nuevo', 'class' => 'fixed-width-sm', 'desc' => 'Solo al crear una combinación. 0 = no se toca.'],
                $switch('JRM_HIDE_NATIVE', 'Ocultar la cantidad y el botón de compra de la plantilla', 'El selector del módulo lleva su propio botón. Desactívalo si tu plantilla necesita el suyo.'),
            ]],
            ['legend' => 'Portes', 'fields' => [
                ['type' => 'text', 'name' => 'JRM_FREE_FROM', 'label' => 'Portes gratis desde (€)', 'class' => 'fixed-width-sm', 'desc' => 'Sale en la ficha y en el mostrador: "Más el transporte, gratis desde X €". Vacío = lo que tenga la tienda en Transporte > Preferencias. 0 = no decir nada de portes gratis.'],
                $switch('JRM_FREE_BAR', 'Barra de "te faltan X € para los portes gratis" en el mostrador', 'En la bolsa y en la barra de la báscula.'),
                $switch('JRM_SHOW_SHIPPING', 'Calcular los portes en la ficha', 'Con los transportistas, zonas y módulos de portes de la tienda.'),
                ['type' => 'select', 'name' => 'JRM_ID_COUNTRY', 'label' => 'País de las provincias', 'options' => ['query' => $countries, 'id' => 'id', 'name' => 'name']],
                ['type' => 'text', 'name' => 'JRM_SHIP_NOTICE', 'label' => 'Aviso junto a los portes', 'desc' => 'Sale en la ficha y en el mostrador debajo del transporte. Ej: A Baleares y las entregas en sábado siempre pagan portes.'],
            ]],
        ];
    }

    protected function helperForm($submit, array $forms, array $values, array $hidden = [])
    {
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->identifier = $this->identifier;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = preg_replace('/&token=[^&]*/', '', $this->adminUrl($hidden));
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->submit_action = $submit;
        $helper->show_toolbar = false;
        $helper->tpl_vars = ['fields_value' => $values, 'languages' => $this->context->controller->getLanguages(), 'id_language' => (int) $this->context->language->id];

        return $helper->generateForm($forms);
    }

    protected function renderSettings()
    {
        $forms = [];
        $values = [];
        foreach ($this->settingsFields() as $i => $block) {
            $forms[] = ['form' => ['legend' => ['title' => $block['legend'], 'icon' => 'icon-cogs'], 'input' => $block['fields'], 'submit' => ['title' => 'Guardar']]];
            foreach ($block['fields'] as $f) {
                $values[$f['name']] = Configuration::get($f['name']);
            }
        }

        return $this->helperForm('submitJrmSettings', $forms, $values, ['jrm_tab' => 'ajustes']);
    }

    protected function processSettings()
    {
        $errors = [];
        $floats = ['JRM_VACUUM_PRICE', 'JRM_CHILD_FACTOR'];
        $ints = ['JRM_TOLERANCE', 'JRM_INITIAL_STOCK', 'JRM_ID_COUNTRY', 'JRM_DEFAULT_TAX', 'JRM_SHOW_SHIPPING', 'JRM_SHOW_CALC', 'JRM_SHOW_ASSISTANT', 'JRM_HIDE_NATIVE', 'JRM_FREE_BAR'];
        $oldVac = (float) Configuration::get('JRM_VACUUM_PRICE');
        $oldTax = (int) Configuration::get('JRM_DEFAULT_TAX');
        foreach ($this->settingsFields() as $block) {
            foreach ($block['fields'] as $f) {
                $k = $f['name'];
                $v = Tools::getValue($k);
                if (in_array($k, $floats, true)) {
                    $v = (float) str_replace(',', '.', (string) $v);
                    if ($v < 0) {
                        $errors[] = '"' . $f['label'] . '" no puede ser negativo.';
                        continue;
                    }
                } elseif (in_array($k, $ints, true)) {
                    $v = max(0, (int) $v);
                } elseif ($k === 'JRM_FREE_FROM') {
                    $v = trim((string) $v) === '' ? '' : (string) max(0, (float) str_replace(',', '.', (string) $v));
                } elseif ($k === 'JRM_FAB') {
                    $v = in_array($v, ['right', 'left'], true) ? $v : '';
                } else {
                    $v = trim(strip_tags((string) $v));
                }
                Configuration::updateValue($k, $v);
            }
        }
        if ($errors) {
            return $this->displayError(implode('<br>', array_map([$this, 'h'], $errors)));
        }
        $msg = 'Ajustes guardados.';
        if ($oldVac != (float) Configuration::get('JRM_VACUUM_PRICE') || $oldTax !== (int) Configuration::get('JRM_DEFAULT_TAX')) {
            if (JrmCatalog::updateVacuumPrice()) {
                $msg .= ' Precio del envasado al vacío actualizado.';
            }
        }

        return $this->displayConfirmation($msg);
    }

    /* ---------------- Listas y formularios de cortes, ocasiones, productos, packs y preguntas ---------------- */

    protected function profileOptions($allowAll = false)
    {
        $out = $allowAll ? [['id' => 0, 'name' => 'Todos los cortes']] : [];
        foreach (JrmData::getAll('profile') as $p) {
            $out[] = ['id' => (int) $p['id_profile'], 'name' => $p['name']];
        }

        return $out;
    }

    protected function productLabel($id)
    {
        $id = (int) $id;
        if (!$id) {
            return '';
        }
        $name = Product::getProductName($id, null, (int) $this->context->language->id);

        return $name ? $name . ' (ID ' . $id . ')' : 'ID ' . $id . ' (no existe)';
    }

    protected function entityTitles()
    {
        return [
            'profile' => ['Cortes', 'corte', 'Cada corte guarda cómo se llama la pieza, los tamaños, el hueso, el margen de gramos y cuánto come una persona. Vale para todos sus productos.'],
            'occasion' => ['Ocasiones', 'ocasión', 'Los planes de la calculadora y del asistente. El multiplicador ajusta los gramos por adulto.'],
            'product' => ['Productos por piezas', 'producto', 'Al guardar un producto se crean o actualizan sus combinaciones de tamaño con el precio exacto por kilo (1 kg a 10 € = 10 €, 2 kg = 20 €) y el peso de envío con el margen de gramos del corte. El precio se cambia aquí, no en la pestaña Precio de PrestaShop. Los productos que ya tienen combinaciones de otros atributos no se tocan.'],
            'pack' => ['Packs', 'pack', 'Ofertas cerradas con precio propio. Cada pack es un pack nativo de PrestaShop con sus piezas dentro, así el stock sale de las piezas. Se crea desactivado para que le pongas la foto.'],
            'faq' => ['Preguntas frecuentes', 'pregunta', 'El asistente las ofrece tal cual. Las que no tienen respuesta no se enseñan.'],
        ];
    }

    protected function renderEntityList($entity)
    {
        $def = JrmData::entities()[$entity];
        list($title, $one, $help) = $this->entityTitles()[$entity];
        $profiles = [];
        foreach (JrmData::getAll('profile') as $p) {
            $profiles[(int) $p['id_profile']] = $p['name'];
        }
        $rows = JrmData::getAll($entity);

        $html = '<div class="panel"><div class="panel-heading"><i class="icon-list"></i> ' . $this->h($title) . ' <span class="badge">' . count($rows) . '</span>'
            . '<span class="panel-heading-action"><a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => $entity, 'jrm_edit' => 1])) . '"><i class="icon-plus"></i> Añadir ' . $this->h($one) . '</a></span></div>';
        $html .= '<p class="help-block">' . $this->h($help) . '</p>';
        if ($entity === 'product') {
            $html .= '<p><a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => 'product', 'jrm_gen_all' => 1])) . '"><i class="icon-refresh"></i> Actualizar las combinaciones de todos</a></p>';
        }
        if ($entity === 'pack') {
            $html .= '<p><a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => 'pack', 'jrm_pack_pending' => 1])) . '"><i class="icon-magic"></i> Crear en la tienda los packs pendientes</a></p>';
        }
        if (!$rows) {
            return $html . '<p class="alert alert-info">Todavía no hay ninguno. Añádelo aquí o súbelo con el Excel.</p></div>';
        }
        $html .= '<div class="table-responsive"><table class="table"><thead><tr>';
        foreach ($def['fields'] as $f) {
            if (!empty($f['list'])) {
                $html .= '<th>' . $this->h($f['label']) . '</th>';
            }
        }
        $html .= '<th></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int) $r[$def['key']];
            $html .= '<tr>';
            foreach ($def['fields'] as $name => $f) {
                if (empty($f['list'])) {
                    continue;
                }
                $v = $r[$name];
                if ($f['type'] === 'bool') {
                    $v = (int) $v ? 'Sí' : 'No';
                } elseif ($f['type'] === 'profile') {
                    $v = (int) $v ? (isset($profiles[(int) $v]) ? $profiles[(int) $v] : '¿?') : 'Todos';
                } elseif ($f['type'] === 'product') {
                    $v = $this->productLabel($v);
                } elseif ($name === 'id_product_pack') {
                    $v = (int) $v ? $this->productLabel($v) : 'Pendiente';
                } elseif ($f['type'] === 'float') {
                    $v = rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
                } elseif ($f['type'] === 'textarea') {
                    $v = Tools::substr(strip_tags((string) $v), 0, 80) . (Tools::strlen((string) $v) > 80 ? '…' : '');
                }
                $html .= '<td>' . $this->h($v) . '</td>';
            }
            $html .= '<td class="text-right" style="white-space:nowrap">';
            if ($entity === 'product') {
                $html .= '<a class="btn btn-default btn-sm" href="' . $this->h($this->adminUrl(['jrm_tab' => 'product', 'jrm_gen' => (int) $r['id_product']])) . '"><i class="icon-refresh"></i> Generar combinaciones</a> ';
                $html .= '<a class="btn btn-default btn-sm" target="_blank" rel="noopener" href="' . $this->h($this->context->link->getProductLink((int) $r['id_product'])) . '"><i class="icon-eye"></i> Ver</a> ';
            }
            if ($entity === 'pack') {
                $html .= '<a class="btn btn-default btn-sm" href="' . $this->h($this->adminUrl(['jrm_tab' => 'pack', 'jrm_pack_sync' => $id])) . '"><i class="icon-magic"></i> ' . ((int) $r['id_product_pack'] ? 'Actualizar en la tienda' : 'Crear en la tienda') . '</a> ';
            }
            $html .= '<a class="btn btn-default btn-sm" href="' . $this->h($this->adminUrl(['jrm_tab' => $entity, 'jrm_edit' => 1, 'jrm_id' => $id])) . '"><i class="icon-pencil"></i> Editar</a> ';
            $html .= '<a class="btn btn-default btn-sm" onclick="return confirm(\'¿Borrar?\');" href="' . $this->h($this->adminUrl(['jrm_tab' => $entity, 'jrm_delete' => 1, 'jrm_id' => $id])) . '"><i class="icon-trash"></i> Borrar</a>';
            $html .= '</td></tr>';
        }

        return $html . '</tbody></table></div></div>';
    }

    protected function renderEntityForm($entity, $id)
    {
        $def = JrmData::entities()[$entity];
        list($title, $one) = $this->entityTitles()[$entity];
        $row = $id ? JrmData::getRow($entity, $id) : null;
        $inputs = [];
        $values = ['jrm_id' => $id];
        foreach ($def['fields'] as $name => $f) {
            $in = ['name' => 'jrm_' . $name, 'label' => $f['label'], 'required' => !empty($f['required'])];
            if (!empty($f['hint'])) {
                $in['desc'] = $f['hint'];
            }
            switch ($f['type']) {
                case 'textarea':
                    $in['type'] = 'textarea';
                    $in['rows'] = 3;
                    break;
                case 'bool':
                    $in['type'] = 'switch';
                    $in['is_bool'] = true;
                    $in['values'] = [['id' => $name . '_on', 'value' => 1, 'label' => 'Sí'], ['id' => $name . '_off', 'value' => 0, 'label' => 'No']];
                    break;
                case 'profile':
                    $in['type'] = 'select';
                    $in['options'] = ['query' => $this->profileOptions(!empty($f['allow_all'])), 'id' => 'id', 'name' => 'name'];
                    break;
                case 'int':
                case 'float':
                    $in['type'] = 'text';
                    $in['class'] = 'fixed-width-md';
                    break;
                case 'product':
                    $in['type'] = 'text';
                    $in['class'] = 'fixed-width-md';
                    if ($row && (int) $row[$name]) {
                        $in['desc'] = (isset($in['desc']) ? $in['desc'] . ' ' : '') . 'Ahora: ' . $this->productLabel($row[$name]) . '.';
                    }
                    break;
                case 'readonly':
                    continue 2;
                default:
                    $in['type'] = 'text';
            }
            $inputs[] = $in;
            $posted = Tools::getValue('jrm_' . $name, null);
            if ($posted !== null && Tools::isSubmit('submitJrmEntity')) {
                $values['jrm_' . $name] = $posted;
            } elseif ($row) {
                $values['jrm_' . $name] = $f['type'] === 'float' ? rtrim(rtrim(number_format((float) $row[$name], 4, ',', ''), '0'), ',') : $row[$name];
            } else {
                $values['jrm_' . $name] = isset($f['default']) ? $f['default'] : '';
            }
        }
        $inputs[] = ['type' => 'hidden', 'name' => 'jrm_id'];
        if ($entity === 'product') {
            $inputs[] = ['type' => 'free', 'name' => 'jrm_note', 'label' => '', 'desc' => 'Al guardar se crean o actualizan las combinaciones de tamaño de este producto. Usa un producto nuevo o una copia, no uno que ya vendas por kilos.'];
            $values['jrm_note'] = '';
        }
        $form = [['form' => [
            'legend' => ['title' => ($row ? 'Editar ' : 'Añadir ') . $one, 'icon' => 'icon-pencil'],
            'input' => $inputs,
            'submit' => ['title' => 'Guardar'],
            'buttons' => [['href' => $this->adminUrl(['jrm_tab' => $entity]), 'title' => 'Volver a la lista', 'icon' => 'process-icon-back']],
        ]]];

        return $this->helperForm('submitJrmEntity', $form, $values, ['jrm_tab' => $entity]);
    }

    protected function processEntitySave($entity)
    {
        $def = JrmData::entities()[$entity];
        $id = (int) Tools::getValue('jrm_id');
        $data = [];
        $errors = [];
        foreach ($def['fields'] as $name => $f) {
            if ($f['type'] === 'readonly') {
                continue;
            }
            $raw = Tools::getValue('jrm_' . $name, '');
            $raw = is_string($raw) ? trim($raw) : $raw;
            if (!empty($f['required']) && ($raw === '' || $raw === null || ($f['type'] === 'profile' && !(int) $raw && empty($f['allow_all'])))) {
                $errors[] = 'Falta "' . $f['label'] . '".';
                continue;
            }
            switch ($f['type']) {
                case 'bool':
                    $data[$name] = (int) (bool) $raw;
                    break;
                case 'int':
                case 'profile':
                case 'product':
                    $data[$name] = (int) $raw;
                    break;
                case 'float':
                    $data[$name] = (float) str_replace(',', '.', (string) $raw);
                    break;
                default:
                    $data[$name] = pSQL(strip_tags((string) $raw));
            }
        }
        if (isset($data['sizes'])) {
            $sizes = JrmData::intList($data['sizes']);
            sort($sizes);
            if (!$sizes) {
                $errors[] = 'Los tamaños tienen que ser gramos separados por comas, por ejemplo 800, 1000, 1200.';
            }
            $data['sizes'] = implode(', ', $sizes);
        }
        if (isset($data['quick_qty'])) {
            $data['quick_qty'] = implode(', ', JrmData::intList($data['quick_qty']));
        }
        if ($entity === 'product' && !$errors) {
            $p = new Product((int) $data['id_product']);
            if (!Validate::isLoadedObject($p)) {
                $errors[] = 'No existe ningún producto con el ID ' . (int) $data['id_product'] . '.';
            } elseif ((int) $data['id_product'] === JrmCatalog::vacuumProductId(false)) {
                $errors[] = 'Ese es el producto de envasado al vacío del módulo, no se puede vender por piezas.';
            } elseif (Pack::isPack((int) $data['id_product'])) {
                $errors[] = 'Ese producto es un pack. Para vender por piezas usa un producto normal.';
            } else {
                $dup = (int) Db::getInstance()->getValue('SELECT `id_jrm_product` FROM `' . _DB_PREFIX_ . 'josramostrador_product` WHERE `id_product` = ' . (int) $data['id_product'] . ' AND `id_jrm_product` <> ' . $id);
                if ($dup) {
                    $errors[] = 'Ese producto ya está configurado. Edítalo en la lista.';
                }
            }
            if ($data['price_kg'] <= 0) {
                $errors[] = 'El precio por kilo tiene que ser mayor que cero.';
            }
            if (isset($data['kilo_products'])) {
                $data['kilo_products'] = implode(', ', array_diff(JrmData::intList($data['kilo_products']), [(int) $data['id_product']]));
            }
        }
        if ($entity === 'pack' && !$errors) {
            if (!JrmData::getProductConfig($data['id_product'])) {
                $errors[] = 'El producto ' . (int) $data['id_product'] . ' no está configurado por piezas. Configúralo antes en Productos.';
            } elseif (!in_array((int) $data['size_g'], JrmData::intList(JrmData::getProductConfig($data['id_product'])['sizes']), true)) {
                $errors[] = 'El tamaño ' . (int) $data['size_g'] . ' g no es uno de los tamaños de ese producto.';
            }
            if ($data['pieces'] < 1 || $data['price'] <= 0) {
                $errors[] = 'El pack necesita al menos una pieza y un precio.';
            }
        }
        if ($entity === 'profile' && !$errors) {
            $data['yield_pct'] = max(1, min(100, (int) $data['yield_pct']));
            $data['margin_g'] = max(0, (int) $data['margin_g']);
            $data['g_person'] = max(1, (int) $data['g_person']);
            if (isset($data['size_persons'])) {
                if (count(JrmData::personsList($data['size_persons'])) > count(JrmData::intList($data['sizes']))) {
                    $errors[] = 'Hay más números en "Para cuántas personas" que tamaños.';
                }
                $data['size_persons'] = JrmData::personsCsv($data['size_persons']);
            }
        }
        if ($entity === 'occasion' && !$errors && $data['multiplier'] <= 0) {
            $errors[] = 'El multiplicador tiene que ser mayor que cero.';
        }
        if ($errors) {
            $this->keepForm = true;

            return $this->displayError(implode('<br>', array_map([$this, 'h'], $errors)));
        }

        $db = Db::getInstance();
        if ($id) {
            $db->update($def['table'], $data, '`' . $def['key'] . '` = ' . $id);
        } else {
            $db->insert($def['table'], $data);
            $id = (int) $db->Insert_ID();
        }
        $out = $this->displayConfirmation('Guardado.');

        if ($entity === 'product') {
            if ((int) $data['vacuum']) {
                JrmCatalog::vacuumProductId(true);
            }
            $out .= $this->processGenerate((int) $data['id_product']);
        } elseif ($entity === 'profile') {
            foreach (JrmData::getAll('product') as $p) {
                if ((int) $p['id_profile'] === $id && JrmData::getSizes($p['id_product'])) {
                    $out .= $this->processGenerate((int) $p['id_product']);
                }
            }
        } elseif ($entity === 'pack') {
            $out .= $this->processPackSync($id);
        }

        return $out;
    }

    protected function processEntityDelete($entity, $id)
    {
        $def = JrmData::entities()[$entity];
        $row = JrmData::getRow($entity, $id);
        if (!$row) {
            return $this->displayError('No se encuentra lo que querías borrar. Puede que ya estuviera borrado.');
        }
        if ($entity === 'profile') {
            $used = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'josramostrador_product` WHERE `id_profile` = ' . (int) $id);
            if ($used) {
                return $this->displayError('No se puede borrar el corte "' . $this->h($row['name']) . '": lo usan ' . $used . ' productos. Cámbiales el corte antes.');
            }
        }
        Db::getInstance()->delete($def['table'], '`' . $def['key'] . '` = ' . (int) $id);
        $msg = 'Borrado.';
        if ($entity === 'product') {
            Db::getInstance()->delete('josramostrador_size', '`id_product` = ' . (int) $row['id_product']);
            $msg .= ' El producto y sus combinaciones siguen en la tienda; solo deja de salir el selector por piezas.';
        }
        if ($entity === 'pack' && (int) $row['id_product_pack']) {
            $msg .= ' El pack sigue en la tienda (ID ' . (int) $row['id_product_pack'] . '); desactívalo o bórralo en Catálogo si ya no lo vendes.';
        }

        return $this->displayConfirmation($msg);
    }

    protected function processGenerate($idProduct)
    {
        try {
            $lines = JrmCatalog::syncProduct($idProduct);

            return $this->displayConfirmation('Combinaciones de "' . $this->h(Product::getProductName($idProduct)) . '" listas:<br>' . implode('<br>', array_map([$this, 'h'], $lines)));
        } catch (Exception $e) {
            return $this->displayError($this->h($e->getMessage()));
        }
    }

    protected function processPackSync($idPack)
    {
        try {
            $idProduct = JrmCatalog::syncPack($idPack);
            $link = $this->context->link->getAdminLink('AdminProducts', true, ['id_product' => $idProduct, 'updateproduct' => 1], ['id_product' => $idProduct, 'updateproduct' => 1]);
            $p = new Product($idProduct);

            return $this->displayConfirmation('Pack "' . $this->h(Product::getProductName($idProduct)) . '" guardado en la tienda (ID ' . (int) $idProduct . ')'
                . ((int) $p->active ? '.' : ', desactivado. <a href="' . $this->h($link) . '">Ponle la foto y actívalo</a>.'));
        } catch (Exception $e) {
            return $this->displayError($this->h($e->getMessage()));
        }
    }

    /* ---------------- Excel ---------------- */

    /** Vista previa pendiente de confirmar (se pinta en la pestaña Excel) */
    protected $previewHtml = '';

    protected function pendingFile()
    {
        $name = (string) Configuration::get('JRM_IMPORT_FILE');
        if (!preg_match('/^jrm_import_[a-f0-9]{32}\.xlsx$/', $name)) {
            return '';
        }
        $file = _PS_CACHE_DIR_ . $name;

        return is_file($file) ? $file : '';
    }

    protected function dropPending()
    {
        $file = $this->pendingFile();
        if ($file) {
            @unlink($file);
        }
        Configuration::deleteByName('JRM_IMPORT_FILE');
    }

    protected function renderExcel()
    {
        if ($this->previewHtml) {
            return $this->previewHtml;
        }
        $html = '<div class="panel"><div class="panel-heading"><i class="icon-upload"></i> Subir el cuestionario del carnicero</div>';
        $html .= '<p>Sube el Excel que te ha devuelto rellenado. Antes de cambiar nada verás qué se va a crear, qué se va a cambiar y qué se salta; solo se importa cuando pulses <strong>Importar</strong>.</p>';
        $html .= '<form method="post" enctype="multipart/form-data" action="' . $this->h($this->adminUrl(['jrm_tab' => 'excel'])) . '" class="form-horizontal">';
        $html .= '<div class="form-group"><label class="control-label col-lg-3">Excel rellenado (.xlsx)</label><div class="col-lg-6"><input type="file" name="jrm_file" accept=".xlsx"></div></div>';
        $html .= '<p class="help-block">Entra lo de la tienda, los cortes, las ocasiones, los packs y las preguntas. De la hoja Productos solo se usan el precio por kilo, los tamaños y lo que hay que saber de los productos que ya tienes elegidos en la pestaña Productos: el módulo no crea productos. No se borra nada.</p>';
        $html .= '<div class="panel-footer"><button type="submit" name="submitJrmImport" value="1" class="btn btn-default pull-right"><i class="process-icon-preview"></i> Ver qué se va a importar</button></div></form></div>';

        $html .= '<div class="panel"><div class="panel-heading"><i class="icon-download"></i> Descargar el cuestionario</div>';
        $html .= '<p>Con todo lo que ya hay configurado. Sirve para pasárselo al carnicero, para cambiar cosas en el Excel y volver a subirlo, o como copia de seguridad.</p>';
        $html .= '<p><a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => 'excel', 'jrm_export' => 1])) . '"><i class="icon-download"></i> Descargar el cuestionario</a></p></div>';

        return $html;
    }

    protected function processUpload()
    {
        if (empty($_FILES['jrm_file']['tmp_name']) || !is_uploaded_file($_FILES['jrm_file']['tmp_name'])) {
            return $this->displayError('No ha llegado ningún archivo. Elige el Excel y pulsa "Ver qué se va a importar".');
        }
        if (Tools::strtolower(pathinfo($_FILES['jrm_file']['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
            return $this->displayError('El archivo tiene que ser un Excel .xlsx. Si es .xls u .ods, ábrelo y guárdalo como "Libro de Excel (.xlsx)".');
        }
        $this->dropPending();
        $name = 'jrm_import_' . md5(uniqid('', true) . mt_rand()) . '.xlsx';
        if (!move_uploaded_file($_FILES['jrm_file']['tmp_name'], _PS_CACHE_DIR_ . $name)) {
            return $this->displayError('No se ha podido guardar el Excel en la carpeta de caché de la tienda (' . $this->h(_PS_CACHE_DIR_) . '). Revisa que PHP pueda escribir en ella.');
        }
        Configuration::updateValue('JRM_IMPORT_FILE', $name);
        $plan = JrmExcel::preview(_PS_CACHE_DIR_ . $name);
        $this->previewHtml = $this->renderPlan($plan, true);

        return '';
    }

    protected function processImport()
    {
        $file = $this->pendingFile();
        if (!$file || Tools::getValue('jrm_import_key') !== Configuration::get('JRM_IMPORT_FILE')) {
            return $this->displayError('La vista previa ha caducado o ya se importó. Vuelve a subir el Excel.');
        }
        $plan = JrmExcel::import($file);
        $this->dropPending();
        $this->previewHtml = $this->renderPlan($plan, false);

        return $this->displayConfirmation('Excel importado.');
    }

    /** Tabla con lo que se importa: hoja, qué, acción y cambios */
    protected function renderPlan(array $plan, $isPreview)
    {
        $labels = ['new' => ['Nuevo', 'success'], 'update' => ['Cambia', 'warning'], 'same' => ['Igual', 'default'], 'skip' => ['Se salta', 'danger']];
        $count = ['new' => 0, 'update' => 0, 'same' => 0, 'skip' => 0];
        foreach ($plan as $p) {
            ++$count[$p['action']];
        }
        $html = '<div class="panel"><div class="panel-heading"><i class="icon-eye"></i> ' . ($isPreview ? 'Esto es lo que se va a importar' : 'Esto es lo que se ha importado') . '</div>';
        $html .= '<p>';
        foreach ($count as $k => $n) {
            $html .= '<span class="label label-' . $labels[$k][1] . '">' . $labels[$k][0] . ': ' . $n . '</span> ';
        }
        $html .= '</p>';
        if (!$plan) {
            $html .= '<p class="alert alert-info">El Excel no tenía filas que importar.</p>';
        } else {
            $html .= '<div class="table-responsive"><table class="table"><thead><tr><th>Hoja</th><th>Qué</th><th></th><th>Cambios</th></tr></thead><tbody>';
            foreach ($plan as $p) {
                if ($p['action'] === 'same' && !$p['note']) {
                    continue;
                }
                $det = '';
                foreach ($p['changes'] as $label => $ch) {
                    $det .= '<div><strong>' . $this->h($label) . ':</strong> ' . ($ch[0] !== '' ? '<span class="text-muted" style="text-decoration:line-through">' . $this->h($ch[0]) . '</span> → ' : '') . $this->h($ch[1]) . '</div>';
                }
                if ($p['note']) {
                    $det .= '<div class="text-muted">' . $this->h($p['note']) . '</div>';
                }
                $html .= '<tr><td>' . $this->h($p['sheet']) . '</td><td>' . $this->h($p['name']) . '</td><td><span class="label label-' . $labels[$p['action']][1] . '">' . $labels[$p['action']][0] . '</span></td><td>' . $det . '</td></tr>';
            }
            $html .= '</tbody></table></div>';
            if ($count['same']) {
                $html .= '<p class="help-block">' . $count['same'] . ' filas ya estaban igual y no se muestran.</p>';
            }
        }
        if ($isPreview) {
            $html .= '<form method="post" action="' . $this->h($this->adminUrl(['jrm_tab' => 'excel'])) . '"><input type="hidden" name="jrm_import_key" value="' . $this->h(Configuration::get('JRM_IMPORT_FILE')) . '">';
            $html .= '<div class="panel-footer"><a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => 'excel', 'jrm_import_cancel' => 1])) . '"><i class="process-icon-cancel"></i> Cancelar</a>';
            $html .= '<button type="submit" name="submitJrmImportConfirm" value="1" class="btn btn-primary pull-right"' . ($count['new'] + $count['update'] ? '' : ' disabled') . '><i class="process-icon-save"></i> Importar</button></div></form>';
        } else {
            $html .= '<div class="panel-footer"><a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => 'excel'])) . '"><i class="process-icon-back"></i> Volver</a></div>';
        }

        return $html . '</div>';
    }

    /* ---------------- Cuestionario web del carnicero ---------------- */

    protected function surveyRow($id)
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'josramostrador_survey` WHERE `id_survey` = ' . (int) $id);

        return $row ?: null;
    }

    protected function surveyUrl($token)
    {
        return $this->context->link->getModuleLink($this->name, 'cuestionario', ['t' => $token], true);
    }

    /** Carnes que salen al crear un cuestionario: los productos ya elegidos en el módulo */
    protected function surveyDefaultMeats()
    {
        $lines = [];
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        foreach (JrmData::getAll('product') as $p) {
            $name = (string) Product::getProductName((int) $p['id_product'], null, $idLang);
            if ($name !== '') {
                $lines[] = $name . ' | ' . (int) $p['id_product'];
            }
        }

        return $lines ? implode("\n", $lines) : "Chuletón\nSolomillo\nEntrecot";
    }

    protected function renderSurveys()
    {
        $action = $this->adminUrl(['jrm_tab' => 'cuestionario']);
        $faq = [];
        foreach (JrmData::getAll('faq') as $f) {
            $faq[] = $f['question'];
        }
        $faqDefault = $faq ? implode("\n", $faq) : "¿La carne llega fresca?\n¿Cuánto tarda el pedido?\n¿Cómo se conserva en la nevera?\n¿Se puede congelar?";

        $html = '<div class="panel"><div class="panel-heading"><i class="icon-list-alt"></i> Cuestionarios del carnicero</div>';
        $html .= '<p>En vez del Excel, el carnicero contesta paso a paso desde el móvil o el ordenador con su enlace (no necesita cuenta). Lo que escribe se guarda solo en la tienda, así que puede dejarlo y seguir otro día o desde otro aparato. Cuando quieras, descargas sus respuestas en el Excel de siempre o las importas con la vista previa.</p>';
        $rows = (array) Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'josramostrador_survey` ORDER BY `id_survey` DESC');
        if (!$rows) {
            $html .= '<p class="alert alert-info">Todavía no hay ninguno. Crea el primero aquí debajo.</p>';
        } else {
            $html .= '<div class="table-responsive"><table class="table"><thead><tr><th>Para</th><th>Enlace para mandarle</th><th>Cómo va</th><th>Último guardado</th><th></th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $d = json_decode((string) $r['data'], true);
                $meats = is_array($d) && !empty($d['meats']) && is_array($d['meats']) ? $d['meats'] : [];
                $done = 0;
                $names = [];
                foreach ($meats as $m) {
                    $ok = !empty($m['done']);
                    $done += $ok ? 1 : 0;
                    $names[] = (isset($m['name']) ? (string) $m['name'] : '') . ($ok ? ' ✓' : '');
                }
                $state = (int) $r['done'] ? '<span class="label label-success">Terminado</span>' : ($done || (is_array($d) && !empty($d['rev'])) ? '<span class="label label-warning">A medias</span>' : '<span class="label label-default">Sin empezar</span>');
                $url = $this->surveyUrl($r['token']);
                $id = (int) $r['id_survey'];
                $html .= '<tr><td><strong>' . $this->h($r['name']) . '</strong>' . (is_array($d) && !empty($d['who']) ? '<br><span class="text-muted">Contesta: ' . $this->h($d['who']) . '</span>' : '') . '</td>';
                $html .= '<td style="min-width:260px"><input type="text" readonly value="' . $this->h($url) . '" onclick="this.select()"> <a href="' . $this->h($url) . '" target="_blank" rel="noopener">Abrir</a>'
                    . ' · <a href="https://wa.me/?text=' . rawurlencode('Hola, este es el cuestionario para la tienda. Se guarda solo y puedes seguir cuando quieras: ' . $url) . '" target="_blank" rel="noopener">Mandar por WhatsApp</a></td>';
                $html .= '<td>' . $state . '<br>' . $done . ' de ' . count($meats) . ' carnes' . ($names ? '<br><span class="text-muted">' . $this->h(implode(', ', $names)) . '</span>' : '') . '</td>';
                $html .= '<td>' . ($r['date_upd'] !== $r['date_add'] ? $this->h(Tools::displayDate($r['date_upd'], null, true)) : '<span class="text-muted">Nada aún</span>') . '</td>';
                $html .= '<td class="text-right" style="white-space:nowrap"><a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => 'cuestionario', 'jrm_survey_xlsx' => $id])) . '"><i class="icon-download"></i> Excel</a> '
                    . '<a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => 'cuestionario', 'jrm_survey_import' => $id])) . '"><i class="icon-eye"></i> Importar en el módulo</a> '
                    . '<a class="btn btn-default" href="' . $this->h($this->adminUrl(['jrm_tab' => 'cuestionario', 'jrm_survey_del' => $id])) . '" onclick="return confirm(\'¿Borrar este cuestionario y lo que ha escrito? El enlace dejará de funcionar.\')"><i class="icon-trash"></i></a></td></tr>';
            }
            $html .= '</tbody></table></div>';
            $html .= '<p class="help-block">"Importar en el módulo" enseña antes qué se va a crear y qué cambia, igual que al subir un Excel. No se cambia nada hasta que pulses Importar.</p>';
        }
        $html .= '</div>';

        $html .= '<form method="post" action="' . $this->h($action) . '" class="form-horizontal"><div class="panel"><div class="panel-heading"><i class="icon-plus"></i> Crear un cuestionario</div>';
        $html .= '<div class="form-group"><label class="control-label col-lg-3 required">Para quién</label><div class="col-lg-6"><input type="text" name="jrm_survey_name" maxlength="120" placeholder="Ej: Paco, carnicería de la plaza"><p class="help-block">Solo lo ves tú, para saber de quién es.</p></div></div>';
        $html .= '<div class="form-group"><label class="control-label col-lg-3">Carnes que le preguntas</label><div class="col-lg-6"><textarea name="jrm_survey_meats" rows="6">' . $this->h($this->surveyDefaultMeats()) . '</textarea>'
            . '<p class="help-block">Una por línea. Él las elige de la lista, la completa y pasa a la siguiente; también puede añadir otras. Si pones <code>Nombre | ID</code>, sus respuestas van a ese producto de la tienda al importar (tiene que estar elegido en la pestaña Productos).</p></div></div>';
        $html .= '<div class="form-group"><label class="control-label col-lg-3">Preguntas de clientes</label><div class="col-lg-6"><textarea name="jrm_survey_faq" rows="5">' . $this->h($faqDefault) . '</textarea>'
            . '<p class="help-block">Una por línea. Le pedimos que conteste las que sepa; puede añadir más.</p></div></div>';
        $html .= '<div class="panel-footer"><button type="submit" name="submitJrmSurvey" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> Crear el enlace</button></div></div></form>';

        return $html;
    }

    protected function processSurveyCreate()
    {
        $name = trim(strip_tags((string) Tools::getValue('jrm_survey_name')));
        if ($name === '') {
            return $this->displayError('Pon para quién es el cuestionario.');
        }
        $meats = [];
        foreach (preg_split('/\R/', (string) Tools::getValue('jrm_survey_meats')) as $line) {
            $parts = array_map('trim', explode('|', strip_tags($line)));
            if ($parts[0] === '') {
                continue;
            }
            $m = ['name' => Tools::substr($parts[0], 0, 120)];
            if (!empty($parts[1]) && (int) $parts[1] > 0) {
                $m['idProduct'] = (int) $parts[1];
            }
            $meats[] = $m;
        }
        $faq = [];
        foreach (preg_split('/\R/', (string) Tools::getValue('jrm_survey_faq')) as $line) {
            $line = trim(strip_tags($line));
            if ($line !== '') {
                $faq[] = ['q' => Tools::substr($line, 0, 250), 'a' => ''];
            }
        }
        $occ = [];
        foreach (JrmData::getAll('occasion') as $o) {
            $occ[] = ['name' => (string) $o['name'], 'm' => (float) $o['multiplier'] ?: 1, 'off' => !(int) $o['active']];
        }
        $data = ['rev' => 0, 'at' => 'intro', 'meats' => $meats, 'occ' => $occ, 'faq' => $faq, 'shop' => new stdClass()];
        $child = (float) Configuration::get('JRM_CHILD_FACTOR');
        if ($child > 0) {
            $data['child'] = $child;
        }
        $now = date('Y-m-d H:i:s');
        $token = md5(uniqid('', true) . mt_rand() . _COOKIE_KEY_);
        Db::getInstance()->insert('josramostrador_survey', [
            'token' => $token,
            'name' => pSQL(Tools::substr($name, 0, 128)),
            'data' => pSQL(json_encode($data), true),
            'done' => 0,
            'date_add' => $now,
            'date_upd' => $now,
        ]);

        return $this->displayConfirmation('Cuestionario creado. Copia el enlace de la lista y mándaselo: ' . $this->h($this->surveyUrl($token)));
    }

    protected function surveyFile($id)
    {
        $r = $this->surveyRow($id);
        if (!$r) {
            throw new Exception('Ese cuestionario ya no existe.');
        }
        $d = json_decode((string) $r['data'], true);
        if (!is_array($d) || empty($d['meats'])) {
            throw new Exception('Todavía no hay respuestas en el cuestionario de ' . $r['name'] . '.');
        }

        return [JrmExcel::surveyBook($d), $r];
    }

    protected function downloadSurvey($id)
    {
        try {
            list($file, $r) = $this->surveyFile($id);
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', Tools::strtolower(Tools::replaceAccentedChars($r['name']))), '-') ?: 'carnicero';
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="cuestionario-' . $slug . '.xlsx"');
            header('Content-Length: ' . filesize($file));
            readfile($file);
            @unlink($file);
            exit;
        } catch (Exception $e) {
            return $this->displayError($this->h($e->getMessage()));
        }
    }

    /** Lo pasa al Excel y enseña la misma vista previa que al subir uno */
    protected function processSurveyImport($id)
    {
        list($file) = $this->surveyFile($id);
        $this->dropPending();
        $name = 'jrm_import_' . md5(uniqid('', true) . mt_rand()) . '.xlsx';
        if (!@rename($file, _PS_CACHE_DIR_ . $name)) {
            @unlink($file);
            throw new Exception('No se ha podido guardar el Excel en la carpeta de caché de la tienda (' . _PS_CACHE_DIR_ . ').');
        }
        Configuration::updateValue('JRM_IMPORT_FILE', $name);
        $this->previewHtml = $this->renderPlan(JrmExcel::preview(_PS_CACHE_DIR_ . $name), true);

        return '';
    }

    /* ---------------- Mostrador (página aparte) ---------------- */

    /** Carpeta de las imágenes del mostrador: fuera del módulo para que una actualización no las borre */
    public static function counterImgDir($create = true)
    {
        $dir = _PS_IMG_DIR_ . 'josramostrador/';
        if ($create && !is_dir($dir)) {
            @mkdir($dir, 0755, true);
            @file_put_contents($dir . 'index.php', "<?php\nheader('Location: ../');\nexit;\n");
        }

        return $dir;
    }

    public static function counterImgUrl($file)
    {
        $file = basename((string) $file);
        if ($file === '' || !is_file(self::counterImgDir(false) . $file)) {
            return '';
        }

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . 'img/josramostrador/' . rawurlencode($file);
    }

    public static function counterKey()
    {
        $key = (string) Configuration::get('JRM_COUNTER_KEY');
        if (!preg_match('/^[A-Za-z0-9]{12,}$/', $key)) {
            $key = Tools::passwdGen(16);
            Configuration::updateValue('JRM_COUNTER_KEY', $key);
        }

        return $key;
    }

    public static function counterSlug()
    {
        $slug = Tools::str2url((string) Configuration::get('JRM_COUNTER_SLUG'));

        return $slug !== '' ? $slug : 'mostrador';
    }

    public function counterUrl($preview = false)
    {
        return $this->context->link->getModuleLink($this->name, 'mostrador', $preview ? ['preview' => self::counterKey()] : [], true);
    }

    /** Dirección limpia: /mostrador (o la que se ponga en la pestaña Mostrador) */
    public function hookModuleRoutes($params)
    {
        return [
            'module-' . $this->name . '-mostrador' => [
                'controller' => 'mostrador',
                'rule' => self::counterSlug(),
                'keywords' => [],
                'params' => ['fc' => 'module', 'module' => $this->name, 'controller' => 'mostrador'],
            ],
        ];
    }

    /**
     * Guarda una imagen subida tal cual (sin redimensionar, para que un GIF o WebP animado siga animado).
     * Devuelve el nombre del archivo, '' si no se subió nada, o lanza una excepción con el motivo.
     */
    protected function saveCounterUpload($field, $prefix, $old = '')
    {
        if (empty($_FILES[$field]['name']) || (isset($_FILES[$field]['error']) && (int) $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE)) {
            return '';
        }
        $f = $_FILES[$field];
        if ((int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            throw new Exception('No ha llegado bien la imagen "' . $f['name'] . '". Puede que pese demasiado para el servidor.');
        }
        $ext = Tools::strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            throw new Exception('La imagen "' . $f['name'] . '" tiene que ser JPG, PNG, GIF o WebP.');
        }
        if ((int) $f['size'] > 5 * 1024 * 1024) {
            throw new Exception('La imagen "' . $f['name'] . '" pesa más de 5 MB. Redúcela un poco.');
        }
        $info = @getimagesize($f['tmp_name']);
        if (!$info || empty($info['mime']) || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            throw new Exception('El archivo "' . $f['name'] . '" no parece una imagen.');
        }
        $dir = self::counterImgDir(true);
        $name = $prefix . '-' . Tools::passwdGen(8) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
            throw new Exception('No se ha podido guardar la imagen en ' . $dir . '. Revisa que PHP pueda escribir en la carpeta img de la tienda.');
        }
        @chmod($dir . $name, 0644);
        $this->dropCounterImg($old);

        return $name;
    }

    protected function dropCounterImg($file)
    {
        $file = basename((string) $file);
        if ($file !== '' && is_file(self::counterImgDir(false) . $file)) {
            @unlink(self::counterImgDir(false) . $file);
        }
    }

    protected function counterProducts()
    {
        return (array) Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'josramostrador_product` ORDER BY `counter_pos` ASC, `id_jrm_product` ASC');
    }

    protected function renderCounter()
    {
        $mode = (int) Configuration::get('JRM_COUNTER_MODE');
        $pub = $this->counterUrl(false);
        $prev = $this->counterUrl(true);
        $action = $this->adminUrl(['jrm_tab' => 'mostrador']);
        $txt = function ($name, $label, $desc = '', $max = 255) {
            return '<div class="form-group"><label class="control-label col-lg-3">' . $this->h($label) . '</label><div class="col-lg-7">'
                . '<input type="text" name="' . $name . '" value="' . $this->h(Configuration::get($name)) . '" maxlength="' . (int) $max . '">'
                . ($desc ? '<p class="help-block">' . $desc . '</p>' : '') . '</div></div>';
        };

        $html = '<form method="post" enctype="multipart/form-data" action="' . $this->h($action) . '" class="form-horizontal">';
        $html .= '<div class="panel"><div class="panel-heading"><i class="icon-shopping-cart"></i> Página del mostrador</div>';
        $html .= '<p>Una página aparte donde el cliente compra como en la carnicería: el carnicero le atiende, toca una pieza, se la pesa en la báscula y la echa a la bolsa, que es el carrito de la tienda. Usa los mismos productos por piezas, los mismos precios y los mismos consejos.</p>';

        $html .= '<div class="form-group"><label class="control-label col-lg-3">Estado</label><div class="col-lg-7"><select name="JRM_COUNTER_MODE">';
        foreach ([0 => 'Cerrado', 1 => 'Solo vista previa (con el enlace secreto)', 2 => 'Abierto a todos'] as $v => $l) {
            $html .= '<option value="' . $v . '"' . ($mode === $v ? ' selected' : '') . '>' . $this->h($l) . '</option>';
        }
        $html .= '</select><p class="help-block">Con "Solo vista previa" puedes probarlo con un producto sin que lo vean los clientes.</p></div></div>';

        $html .= '<div class="form-group"><label class="control-label col-lg-3">Enlaces</label><div class="col-lg-7">';
        $html .= '<p><strong>Vista previa:</strong> <a href="' . $this->h($prev) . '" target="_blank" rel="noopener">' . $this->h($prev) . '</a>'
            . ' <a class="btn btn-default btn-xs" href="' . $this->h($this->adminUrl(['jrm_tab' => 'mostrador', 'jrm_counter_newkey' => 1])) . '">Cambiar enlace</a></p>';
        $html .= '<p><strong>Para los clientes:</strong> ' . ($mode === 2 ? '<a href="' . $this->h($pub) . '" target="_blank" rel="noopener">' . $this->h($pub) . '</a>' : '<span class="text-muted">' . $this->h($pub) . ' (todavía cerrado)</span>') . '</p>';
        $html .= '<p class="help-block">Ponlo en el menú de la tienda o en un banner. Si la dirección corta da error, entra en Preferencias &gt; Tráfico y SEO y guarda sin cambiar nada para que la tienda la apunte.</p></div></div>';

        $html .= $txt('JRM_COUNTER_SLUG', 'Dirección', 'Lo que va después del dominio. Ej: mostrador', 64);
        $html .= $txt('JRM_COUNTER_TITLE', 'Título de la página', '', 128);
        $html .= $txt('JRM_COUNTER_META', 'Texto para Google', 'La descripción que sale en los buscadores.', 255);
        $html .= '<div class="form-group"><label class="control-label col-lg-3">Botones flotantes</label><div class="col-lg-7"><label style="font-weight:normal"><input type="checkbox" name="JRM_COUNTER_HIDE_FLOATS" value="1"'
            . ((int) Configuration::get('JRM_COUNTER_HIDE_FLOATS') ? ' checked' : '') . '> Ocultarlos en esta página</label>'
            . '<p class="help-block">WhatsApp, chats, "volver arriba" y lo que otros módulos dejan flotando. Solo en el mostrador; la cabecera fija y el botón de las cookies se quedan.</p></div></div>';
        $html .= $txt('JRM_COUNTER_WEIGH', 'Segundos pesando', 'Lo que tarda la báscula en marcar el peso. Ej: 1,5', 5);
        $html .= $txt('JRM_COUNTER_TICKET', 'Segundos que se ve la etiqueta', 'Antes de que la pieza caiga en la bolsa. Ej: 2,5', 5);
        $html .= '</div>';

        // Carnicero
        $img = self::counterImgUrl(Configuration::get('JRM_COUNTER_IMG'));
        $html .= '<div class="panel"><div class="panel-heading"><i class="icon-user"></i> El carnicero</div>';
        $html .= $txt('JRM_COUNTER_NAME', 'Nombre', 'Ej: Pepe. Vacío = no dice su nombre y sale "' . $this->h(Configuration::get('JRM_ASSISTANT_NAME')) . '".', 40);
        $html .= $txt('JRM_COUNTER_ASK', 'Lo que pregunta al saludar', 'Delante va "¡Buenos días!", "¡Buenas tardes!" o "¡Buenas noches!" según la hora.', 120);
        $html .= '<div class="form-group"><label class="control-label col-lg-3">Imagen</label><div class="col-lg-7">';
        if ($img) {
            $html .= '<p><img src="' . $this->h($img) . '" alt="" style="max-height:120px;max-width:200px;background:#f4efe6;border-radius:6px;padding:4px"></p>'
                . '<p><label style="font-weight:normal"><input type="checkbox" name="jrm_counter_img_drop" value="1"> Quitar la imagen y volver al carnicero dibujado</label></p>';
        }
        $html .= '<input type="file" name="jrm_counter_img" accept=".jpg,.jpeg,.png,.gif,.webp">';
        $html .= '<p class="help-block">PNG, GIF o WebP (también animados), hasta 5 MB. Mejor con fondo transparente y de cintura para arriba: el mostrador le tapa la parte de abajo. Sin imagen sale un carnicero dibujado.</p></div></div>';
        $html .= '</div>';

        // Productos de la vitrina
        $rows = $this->counterProducts();
        $html .= '<div class="panel"><div class="panel-heading"><i class="icon-th"></i> Lo que sale en la vitrina</div>';
        if (!$rows) {
            $html .= '<p class="alert alert-info">Todavía no hay productos por piezas. Añádelos en la pestaña Productos y saldrán aquí.</p>';
        } else {
            $html .= '<p class="help-block">Solo pueden salir los productos por piezas activos. Sus packs activos salen solos al lado. La foto es la de portada del producto, salvo que subas otra solo para el mostrador (por ejemplo la pieza recortada, sin fondo).</p>';
            $html .= '<div class="table-responsive"><table class="table"><thead><tr><th>En la vitrina</th><th>Orden</th><th>Producto</th><th>Foto en el mostrador</th><th>Cambiar foto</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $id = (int) $r['id_jrm_product'];
                $own = self::counterImgUrl($r['counter_img']);
                $shown = $own ?: $this->productCoverUrl((int) $r['id_product']);
                $html .= '<tr><td><input type="checkbox" name="jrm_counter[' . $id . ']" value="1"' . ((int) $r['counter'] ? ' checked' : '') . '>'
                    . ((int) $r['active'] ? '' : ' <span class="label label-default">Inactivo</span>') . '</td>'
                    . '<td><input type="text" class="fixed-width-xs" name="jrm_counter_pos[' . $id . ']" value="' . (int) $r['counter_pos'] . '"></td>'
                    . '<td>' . $this->h($this->productLabel($r['id_product'])) . '</td>'
                    . '<td>' . ($shown ? '<img src="' . $this->h($shown) . '" alt="" style="height:56px;border-radius:4px">' : '<span class="text-muted">Dibujo</span>')
                    . ($own ? '<br><label style="font-weight:normal"><input type="checkbox" name="jrm_counter_img_drop_p[' . $id . ']" value="1"> Volver a la de la ficha</label>' : '') . '</td>'
                    . '<td><input type="file" name="jrm_counter_img_' . $id . '" accept=".jpg,.jpeg,.png,.gif,.webp"></td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '<div class="panel-footer"><button type="submit" name="submitJrmCounter" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> Guardar</button></div></div>';
        $html .= '<p class="help-block">Lo que pregunta y aconseja el carnicero sale de las pestañas Ocasiones, Cortes, Productos y Preguntas (o del Excel).</p>';

        return $html . '</form>';
    }

    protected function processCounter()
    {
        $errors = [];
        $mode = (int) Tools::getValue('JRM_COUNTER_MODE');
        Configuration::updateValue('JRM_COUNTER_MODE', in_array($mode, [0, 1, 2], true) ? $mode : 0);
        $slug = Tools::str2url((string) Tools::getValue('JRM_COUNTER_SLUG'));
        Configuration::updateValue('JRM_COUNTER_SLUG', $slug !== '' ? $slug : 'mostrador');
        Configuration::updateValue('JRM_COUNTER_HIDE_FLOATS', Tools::getValue('JRM_COUNTER_HIDE_FLOATS') ? 1 : 0);
        foreach (['JRM_COUNTER_WEIGH' => [0.3, 10], 'JRM_COUNTER_TICKET' => [0.5, 15]] as $k => $lim) {
            $v = (float) str_replace(',', '.', (string) Tools::getValue($k));
            Configuration::updateValue($k, $v > 0 ? max($lim[0], min($lim[1], $v)) : self::defaults()[$k]);
        }
        foreach (['JRM_COUNTER_TITLE', 'JRM_COUNTER_META', 'JRM_COUNTER_NAME', 'JRM_COUNTER_ASK'] as $k) {
            Configuration::updateValue($k, trim(strip_tags((string) Tools::getValue($k))));
        }
        if (trim((string) Configuration::get('JRM_COUNTER_TITLE')) === '') {
            Configuration::updateValue('JRM_COUNTER_TITLE', 'El mostrador');
        }
        if (trim((string) Configuration::get('JRM_COUNTER_ASK')) === '') {
            Configuration::updateValue('JRM_COUNTER_ASK', '¿Qué te pongo hoy?');
        }

        $old = (string) Configuration::get('JRM_COUNTER_IMG');
        try {
            $new = $this->saveCounterUpload('jrm_counter_img', 'carnicero', $old);
            if ($new !== '') {
                Configuration::updateValue('JRM_COUNTER_IMG', $new);
            } elseif (Tools::getValue('jrm_counter_img_drop')) {
                $this->dropCounterImg($old);
                Configuration::updateValue('JRM_COUNTER_IMG', '');
            }
        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }

        $on = (array) Tools::getValue('jrm_counter', []);
        $pos = (array) Tools::getValue('jrm_counter_pos', []);
        $dropP = (array) Tools::getValue('jrm_counter_img_drop_p', []);
        foreach ($this->counterProducts() as $r) {
            $id = (int) $r['id_jrm_product'];
            $data = ['counter' => !empty($on[$id]) ? 1 : 0, 'counter_pos' => isset($pos[$id]) ? (int) $pos[$id] : (int) $r['counter_pos']];
            try {
                $new = $this->saveCounterUpload('jrm_counter_img_' . $id, 'producto-' . (int) $r['id_product'], $r['counter_img']);
                if ($new !== '') {
                    $data['counter_img'] = pSQL($new);
                } elseif (!empty($dropP[$id])) {
                    $this->dropCounterImg($r['counter_img']);
                    $data['counter_img'] = '';
                }
            } catch (Exception $e) {
                $errors[] = $e->getMessage();
            }
            Db::getInstance()->update('josramostrador_product', $data, '`id_jrm_product` = ' . $id);
        }
        if ($errors) {
            return $this->displayError('Guardado, pero con avisos:<br>' . implode('<br>', array_map([$this, 'h'], $errors)));
        }

        return $this->displayConfirmation('Mostrador guardado.');
    }

    /** Foto de portada del producto para la vitrina ('' si no tiene) */
    public function productCoverUrl($idProduct)
    {
        $idLang = (int) $this->context->language->id;
        $cover = Product::getCover((int) $idProduct);
        if (!$cover || empty($cover['id_image'])) {
            return '';
        }
        $rewrite = Db::getInstance()->getValue('SELECT `link_rewrite` FROM `' . _DB_PREFIX_ . 'product_lang` WHERE `id_product` = ' . (int) $idProduct
            . ' AND `id_lang` = ' . $idLang . ' AND `id_shop` = ' . (int) $this->context->shop->id);
        $type = method_exists('ImageType', 'getFormattedName') ? ImageType::getFormattedName('home') : 'home_default';

        return $this->context->link->getImageLink($rewrite ?: 'producto', (int) $cover['id_image'], $type);
    }

    /** Importe desde el que los portes son gratis (0 = no se dice nada) */
    public function freeFrom()
    {
        $own = (string) Configuration::get('JRM_FREE_FROM');
        $free = $own !== '' ? (float) $own : (float) Configuration::get('PS_SHIPPING_FREE_PRICE');
        if ($free > 0 && isset($this->context->currency->id)) {
            $free = (float) Tools::convertPrice($free, $this->context->currency);
        }

        return round(max(0, $free), 2);
    }

    /** Lo que se dice del transporte en la ficha y en el mostrador */
    public function shipInfo()
    {
        return [
            'free' => $this->freeFrom(),
            'bar' => (int) Configuration::get('JRM_FREE_BAR'),
            'notice' => (string) Configuration::get('JRM_SHIP_NOTICE'),
        ];
    }

    /** La bolsa del mostrador: el carrito de la tienda en líneas sencillas */
    public function counterCart()
    {
        $cart = $this->context->cart;
        $out = ['lines' => [], 'total' => 0, 'count' => 0, 'free' => 0, 'freeLeft' => 0];
        $out['free'] = $this->freeFrom();
        if (!$cart || !Validate::isLoadedObject($cart)) {
            $out['freeLeft'] = $out['free'];

            return $out;
        }
        $vacId = JrmCatalog::vacuumProductId(false);
        foreach ($cart->getProducts(true) as $p) {
            $isVac = (int) $p['id_product'] === $vacId;
            $out['lines'][] = [
                'id' => (int) $p['id_product'],
                'ipa' => (int) $p['id_product_attribute'],
                'name' => (string) $p['name'],
                'attr' => isset($p['attributes_small']) ? (string) $p['attributes_small'] : '',
                'qty' => (int) $p['cart_quantity'],
                'total' => round((float) $p['total_wt'], 2),
                'vac' => $isVac ? 1 : 0,
            ];
            if (!$isVac) {
                $out['count'] += (int) $p['cart_quantity'];
            }
        }
        $out['total'] = round((float) $cart->getOrderTotal(true, Cart::ONLY_PRODUCTS), 2);
        $out['freeLeft'] = $out['free'] > 0 ? max(0, round($out['free'] - $out['total'], 2)) : 0;

        return $out;
    }

    /** Todo lo que necesita la página del mostrador */
    public function buildCounterData()
    {
        $idLang = (int) $this->context->language->id;
        $rows = (array) Db::getInstance()->executeS('SELECT jp.* FROM `' . _DB_PREFIX_ . 'josramostrador_product` jp
            INNER JOIN `' . _DB_PREFIX_ . 'product` p ON (p.`id_product` = jp.`id_product` AND p.`active` = 1)
            WHERE jp.`active` = 1 AND jp.`counter` = 1 ORDER BY jp.`counter_pos` ASC, jp.`id_jrm_product` ASC');
        $items = [];
        $packs = [];
        $base = null;
        foreach ($rows as $r) {
            $d = $this->buildFrontData((int) $r['id_product']);
            if (!$d) {
                continue;
            }
            if ($base === null) {
                $base = $d;
            }
            $img = self::counterImgUrl($r['counter_img']) ?: $this->productCoverUrl((int) $r['id_product']);
            $sizes = [];
            foreach ($d['sizes'] as $s) {
                $sizes[] = ['g' => $s['g'], 'ipa' => $s['ipa'], 'label' => $s['label'], 'price' => $s['price'], 'available' => $s['available'], 'stock' => $s['stock']];
            }
            $items[] = [
                'id' => (int) $r['id_product'],
                'name' => $d['name'],
                'priceKg' => $d['priceKg'],
                'sizes' => $sizes,
                'defaultSize' => $d['defaultSize'],
                'quick' => $d['quick'],
                'vacuum' => $d['vacuum'] ? (float) $d['vacuum']['price'] : 0,
                'profile' => $d['profile'],
                'info' => $d['info'],
                'tips' => $d['tips'],
                'img' => $img,
                'own' => self::counterImgUrl($r['counter_img']) ? 1 : 0,
                'url' => $this->context->link->getProductLink((int) $r['id_product']),
            ];
            foreach ($d['packs'] as $pk) {
                $packs[] = [
                    'id' => $pk['id'],
                    'name' => $pk['name'],
                    'price' => $pk['price'],
                    'regular' => $pk['regular'],
                    'pieces' => $pk['pieces'],
                    'g' => $pk['g'],
                    'of' => (int) $r['id_product'],
                    'img' => $this->productCoverUrl($pk['id']),
                    'url' => $pk['url'],
                ];
            }
        }

        $faq = [];
        foreach ((array) Db::getInstance()->executeS('SELECT `question`, `answer` FROM `' . _DB_PREFIX_ . 'josramostrador_faq`
            WHERE `answer` IS NOT NULL AND `answer` <> \'\' ORDER BY `id_faq`') as $f) {
            $faq[] = ['q' => $f['question'], 'a' => $f['answer']];
        }
        $occasions = [];
        foreach (JrmData::getAll('occasion') as $o) {
            if ((int) $o['active']) {
                $occasions[] = ['name' => $o['name'], 'm' => (float) $o['multiplier']];
            }
        }
        if (!$occasions) {
            $occasions[] = ['name' => 'Comida normal', 'm' => 1];
        }
        $name = trim((string) Configuration::get('JRM_COUNTER_NAME'));

        return [
            'items' => $items,
            'packs' => $packs,
            'faq' => $faq,
            'occasions' => $occasions,
            'child' => (float) Configuration::get('JRM_CHILD_FACTOR'),
            'tolerance' => (int) Configuration::get('JRM_TOLERANCE'),
            'butcher' => [
                'name' => $name,
                'label' => $name !== '' ? $name : (string) Configuration::get('JRM_ASSISTANT_NAME'),
                'ask' => (string) Configuration::get('JRM_COUNTER_ASK'),
                'img' => self::counterImgUrl(Configuration::get('JRM_COUNTER_IMG')),
                'phones' => (string) Configuration::get('JRM_PHONES'),
            ],
            'cart' => $this->counterCart(),
            'ship' => $this->shipInfo(),
            'hideFloats' => (int) Configuration::get('JRM_COUNTER_HIDE_FLOATS'),
            'timing' => [
                'weigh' => (int) round(1000 * (float) Configuration::get('JRM_COUNTER_WEIGH')),
                'ticket' => (int) round(1000 * (float) Configuration::get('JRM_COUNTER_TICKET')),
            ],
            'currency' => $base ? $base['currency'] : $this->context->currency->iso_code,
            'locale' => $base ? $base['locale'] : 'es-ES',
            'api' => $this->context->link->getModuleLink($this->name, 'api', [], true),
            'cartUrl' => $this->context->link->getPageLink('cart', true),
            'cartPage' => $this->context->link->getPageLink('cart', true, null, ['action' => 'show']),
            'orderUrl' => $this->context->link->getPageLink('order', true),
            'homeUrl' => $this->context->link->getPageLink('index', true),
            'token' => Tools::getToken(false),
        ];
    }

    /* ---------------- Estadísticas ---------------- */

    protected function renderStats()
    {
        $days = (int) Tools::getValue('jrm_days', 30);
        if (!in_array($days, [7, 30, 90, 365], true)) {
            $days = 30;
        }
        $since = date('Y-m-d H:i:s', time() - $days * 86400);
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $names = [
            'view' => 'Visitas a fichas por piezas', 'size' => 'Eligen un tamaño', 'qty' => 'Usan las cantidades rápidas', 'vacuum' => 'Eligen envasado al vacío',
            'pack' => 'Añaden un pack', 'calc' => 'Abren la calculadora', 'chat' => 'Abren el asistente', 'chat_end' => 'Llegan a la recomendación del asistente',
            'add' => 'Añaden piezas al carrito', 'ship' => 'Calculan los portes', 'kilo_link' => 'Pasan de la ficha por kilos a la de piezas',
            'counter_view' => 'Visitas al mostrador', 'counter_chat' => 'Piden consejo al carnicero del mostrador', 'counter_add' => 'Añaden desde el mostrador',
        ];
        $counts = [];
        foreach ((array) $db->executeS('SELECT `event`, COUNT(*) n FROM `' . $p . 'josramostrador_stat` WHERE `date_add` >= \'' . pSQL($since) . '\' GROUP BY `event`') as $r) {
            $counts[$r['event']] = (int) $r['n'];
        }
        $html = '<div class="panel"><div class="panel-heading"><i class="icon-bar-chart"></i> Uso de la ficha por piezas</div><p>';
        foreach ([7, 30, 90, 365] as $d) {
            $html .= '<a class="btn btn-' . ($d === $days ? 'primary' : 'default') . ' btn-sm" href="' . $this->h($this->adminUrl(['jrm_tab' => 'stats', 'jrm_days' => $d])) . '">' . ($d === 365 ? 'Último año' : 'Últimos ' . $d . ' días') . '</a> ';
        }
        $html .= '</p><table class="table"><tbody>';
        $views = isset($counts['view']) ? $counts['view'] : 0;
        foreach ($names as $k => $label) {
            $n = isset($counts[$k]) ? $counts[$k] : 0;
            $pct = ($views && !in_array($k, ['view', 'kilo_link', 'counter_view', 'counter_chat', 'counter_add'], true)) ? ' <span class="text-muted">(' . round($n * 100 / $views) . ' % de las visitas)</span>' : '';
            $html .= '<tr><td>' . $this->h($label) . '</td><td class="text-right"><strong>' . $n . '</strong>' . $pct . '</td></tr>';
        }
        $html .= '</tbody></table></div>';

        $rows = (array) $db->executeS('SELECT `id_product`, SUM(`event` = \'view\') v, SUM(`event` = \'add\') a, SUM(`event` = \'pack\') pk, SUM(`event` IN (\'calc\', \'chat\')) h
            FROM `' . $p . 'josramostrador_stat` WHERE `date_add` >= \'' . pSQL($since) . '\' GROUP BY `id_product` ORDER BY v DESC LIMIT 30');
        if ($rows) {
            $html .= '<div class="panel"><div class="panel-heading">Por producto</div><table class="table"><thead><tr><th>Producto</th><th class="text-right">Visitas</th><th class="text-right">Piden ayuda</th><th class="text-right">Añaden piezas</th><th class="text-right">Añaden pack</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $html .= '<tr><td>' . $this->h($this->productLabel($r['id_product'])) . '</td><td class="text-right">' . (int) $r['v'] . '</td><td class="text-right">' . (int) $r['h'] . '</td><td class="text-right">' . (int) $r['a'] . '</td><td class="text-right">' . (int) $r['pk'] . '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        }

        $top = (array) $db->executeS('SELECT `event`, `label`, COUNT(*) n FROM `' . $p . 'josramostrador_stat` WHERE `date_add` >= \'' . pSQL($since) . '\'
            AND `event` IN (\'size\', \'calc\', \'chat_end\', \'pack\', \'ship\') AND `label` <> \'\' GROUP BY `event`, `label` ORDER BY n DESC LIMIT 25');
        if ($top) {
            $html .= '<div class="panel"><div class="panel-heading">Lo más elegido</div><table class="table"><thead><tr><th>Qué</th><th>Detalle</th><th class="text-right">Veces</th></tr></thead><tbody>';
            foreach ($top as $r) {
                $html .= '<tr><td>' . $this->h($names[$r['event']]) . '</td><td>' . $this->h($r['label']) . '</td><td class="text-right">' . (int) $r['n'] . '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '<p><a class="btn btn-default btn-sm" onclick="return confirm(\'¿Borrar todas las estadísticas?\');" href="' . $this->h($this->adminUrl(['jrm_tab' => 'stats', 'jrm_stats_clear' => 1])) . '"><i class="icon-trash"></i> Borrar estadísticas</a></p>';

        return $html;
    }

    /* ---------------- Pestaña en la ficha del producto (back-office) ---------------- */

    public function hookDisplayAdminProductsExtra($params)
    {
        $id = isset($params['id_product']) ? (int) $params['id_product'] : (int) Tools::getValue('id_product');
        $cfg = $id ? JrmData::getProductConfig($id) : null;
        $this->context->smarty->assign([
            'jrm_cfg' => $cfg,
            'jrm_price_kg' => $cfg ? number_format((float) $cfg['price_kg'], 2, ',', '.') : '',
            'jrm_profile' => $cfg ? JrmData::getProfile($cfg['id_profile']) : null,
            'jrm_sizes' => $cfg ? count(JrmData::getSizes($id)) : 0,
            'jrm_is_kilo' => $id ? JrmData::findPiecesProductForKilo($id) : 0,
            'jrm_url_edit' => $cfg ? $this->adminUrl(['jrm_tab' => 'product', 'jrm_edit' => 1, 'jrm_id' => (int) $cfg['id_jrm_product']]) : '',
            'jrm_url_new' => $this->adminUrl(['jrm_tab' => 'product', 'jrm_edit' => 1]),
            'jrm_url_list' => $this->adminUrl(['jrm_tab' => 'product']),
            'jrm_id_product' => $id,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/product_tab.tpl');
    }

    /* =====================================================================
     * Tienda
     * ===================================================================== */

    protected function currentProductId()
    {
        $c = $this->context->controller;
        if (!$c || !isset($c->php_self) || $c->php_self !== 'product') {
            return 0;
        }

        return (int) Tools::getValue('id_product');
    }

    public function hookActionFrontControllerSetMedia($params)
    {
        $id = $this->currentProductId();
        if (!$id) {
            return;
        }
        $data = $this->buildFrontData($id);
        $kilo = $data ? 0 : JrmData::findPiecesProductForKilo($id);
        if (!$data && !$kilo) {
            return;
        }
        $c = $this->context->controller;
        $c->registerStylesheet('jrm-front', 'modules/' . $this->name . '/views/css/front.css', ['media' => 'all', 'priority' => 200]);
        $c->registerJavascript('jrm-front', 'modules/' . $this->name . '/views/js/front.js', ['position' => 'bottom', 'priority' => 200]);
        if ($data) {
            Media::addJsDef(['jrmData' => $data]);
        } else {
            Media::addJsDef(['jrmData' => ['kiloOnly' => 1, 'idProduct' => $id, 'api' => $this->context->link->getModuleLink($this->name, 'api', [], true), 'token' => Tools::getToken(false)]]);
        }
    }

    protected function price($idProduct, $ipa = null)
    {
        return round((float) Product::getPriceStatic((int) $idProduct, true, $ipa, 2), 2);
    }

    /** Todo lo que necesita la ficha, o null si el producto no se vende por piezas */
    public function buildFrontData($idProduct)
    {
        $cfg = JrmData::getProductConfig($idProduct, true);
        if (!$cfg) {
            return null;
        }
        $profile = JrmData::getProfile($cfg['id_profile']);
        $map = JrmData::getSizes($idProduct);
        if (!$profile || !$map) {
            return null;
        }
        $idLang = (int) $this->context->language->id;
        $product = new Product((int) $idProduct, false, $idLang);
        if (!Validate::isLoadedObject($product) || !$product->active) {
            return null;
        }
        $allowOos = Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock((int) $idProduct));
        $defaultIpa = (int) Product::getDefaultAttribute((int) $idProduct);
        $sizes = [];
        $default = 0;
        $wanted = JrmData::intList($cfg['sizes']);
        sort($wanted);
        foreach ($wanted as $g) {
            if (!isset($map[$g])) {
                continue;
            }
            $ipa = (int) $map[$g]['id_product_attribute'];
            $qty = (int) StockAvailable::getQuantityAvailableByProduct((int) $idProduct, $ipa);
            $sizes[] = [
                'g' => $g,
                'ipa' => $ipa,
                'attr' => (int) $map[$g]['id_attribute'],
                'label' => JrmData::sizeLabel($profile, $g),
                'price' => $this->price($idProduct, $ipa),
                'available' => ($qty > 0 || $allowOos) ? 1 : 0,
                'stock' => $allowOos ? 999 : max(0, $qty),
            ];
            if ($ipa === $defaultIpa) {
                $default = $g;
            }
        }
        if (!$sizes) {
            return null;
        }
        if (!$default) {
            $default = $sizes[(int) floor((count($sizes) - 1) / 2)]['g'];
        }

        $vacId = JrmCatalog::vacuumProductId(false);
        $packs = [];
        foreach ((array) Db::getInstance()->executeS('SELECT jp.* FROM `' . _DB_PREFIX_ . 'josramostrador_pack` jp
            INNER JOIN `' . _DB_PREFIX_ . 'product` p ON (p.`id_product` = jp.`id_product_pack` AND p.`active` = 1)
            WHERE jp.`id_product` = ' . (int) $idProduct . ' ORDER BY jp.`price` ASC') as $pk) {
            $packs[] = [
                'id' => (int) $pk['id_product_pack'],
                'name' => Product::getProductName((int) $pk['id_product_pack'], null, $idLang) ?: $pk['name'],
                'pieces' => (int) $pk['pieces'],
                'g' => (int) $pk['size_g'],
                'price' => $this->price($pk['id_product_pack']),
                'regular' => round((int) $pk['pieces'] * $this->price($idProduct, isset($map[(int) $pk['size_g']]) ? (int) $map[(int) $pk['size_g']]['id_product_attribute'] : null), 2),
                'url' => $this->context->link->getProductLink((int) $pk['id_product_pack']),
            ];
        }

        $faq = [];
        foreach ((array) Db::getInstance()->executeS('SELECT `question`, `answer` FROM `' . _DB_PREFIX_ . 'josramostrador_faq`
            WHERE `answer` IS NOT NULL AND `answer` <> \'\' AND `id_profile` IN (0, ' . (int) $profile['id_profile'] . ') ORDER BY `id_faq`') as $f) {
            $faq[] = ['q' => $f['question'], 'a' => $f['answer']];
        }

        $occasions = [];
        foreach (JrmData::getAll('occasion') as $o) {
            if ((int) $o['active']) {
                $occasions[] = ['name' => $o['name'], 'm' => (float) $o['multiplier']];
            }
        }
        if (!$occasions) {
            $occasions[] = ['name' => 'Comida normal', 'm' => 1];
        }

        $others = [];
        foreach ((array) Db::getInstance()->executeS('SELECT jp.`id_product` FROM `' . _DB_PREFIX_ . 'josramostrador_product` jp
            INNER JOIN `' . _DB_PREFIX_ . 'product` p ON (p.`id_product` = jp.`id_product` AND p.`active` = 1)
            WHERE jp.`active` = 1 AND jp.`id_product` <> ' . (int) $idProduct . ' ORDER BY jp.`id_jrm_product` LIMIT 6') as $o) {
            $others[] = ['name' => Product::getProductName((int) $o['id_product'], null, $idLang), 'url' => $this->context->link->getProductLink((int) $o['id_product'])];
        }

        $methods = array_map('trim', explode('|', (string) Configuration::get('JRM_METHODS')));
        $keys = ['brasa', 'plancha', 'sarten', 'horno'];
        $tips = [];
        foreach ($keys as $i => $k) {
            if (trim((string) $profile['tip_' . $k]) !== '') {
                $tips[] = ['key' => $k, 'label' => isset($methods[$i]) && $methods[$i] !== '' ? $methods[$i] : $k, 'tip' => $profile['tip_' . $k]];
            }
        }

        $shipping = null;
        if ((int) Configuration::get('JRM_SHOW_SHIPPING')) {
            $idCountry = (int) Configuration::get('JRM_ID_COUNTRY') ?: (int) Configuration::get('PS_COUNTRY_DEFAULT');
            $country = new Country($idCountry, $idLang);
            if (Validate::isLoadedObject($country) && $country->active) {
                $states = [];
                if ($country->contains_states) {
                    foreach ((array) State::getStatesByIdCountry($idCountry, true) as $s) {
                        $states[] = ['id' => (int) $s['id_state'], 'name' => $s['name']];
                    }
                    usort($states, function ($a, $b) {
                        return strcoll($a['name'], $b['name']);
                    });
                }
                $defState = 0;
                if ($this->context->customer && $this->context->customer->isLogged()) {
                    $idAddr = (int) Address::getFirstCustomerAddressId((int) $this->context->customer->id);
                    if ($idAddr) {
                        $a = new Address($idAddr);
                        if ((int) $a->id_country === $idCountry) {
                            $defState = (int) $a->id_state;
                        }
                    }
                }
                $shipping = ['country' => $idCountry, 'countryName' => $country->name, 'states' => $states, 'state' => $defState, 'notice' => (string) Configuration::get('JRM_SHIP_NOTICE')];
            }
        }

        $locale = isset($this->context->language->locale) && $this->context->language->locale ? $this->context->language->locale : (isset($this->context->language->language_code) ? $this->context->language->language_code : 'es-ES');

        return [
            'idProduct' => (int) $idProduct,
            'name' => $product->name,
            'group' => (int) Configuration::get('JRM_ID_ATTR_GROUP'),
            'sizes' => $sizes,
            'defaultSize' => (int) $default,
            'priceKg' => (float) $cfg['price_kg'],
            'quick' => JrmData::intList($cfg['quick_qty']),
            'info' => (string) $cfg['info'],
            'profile' => [
                'name' => $profile['name'],
                'singular' => $profile['singular'],
                'plural' => $profile['plural'],
                'feminine' => (int) $profile['feminine'],
                'bone' => (int) $profile['has_bone'],
                'yield' => (int) $profile['yield_pct'],
                'gPerson' => JrmData::gramsPerPerson($profile),
                'persons' => (object) JrmData::personsMap($profile),
                'notes' => (string) $profile['notes'],
            ],
            'tips' => $tips,
            'vacuum' => ((int) $cfg['vacuum'] && $vacId) ? ['price' => $this->price($vacId)] : null,
            'packs' => $packs,
            'packsTitle' => (string) Configuration::get('JRM_PACKS_TITLE'),
            'faq' => $faq,
            'occasions' => $occasions,
            'others' => $others,
            'child' => (float) Configuration::get('JRM_CHILD_FACTOR'),
            'tolerance' => (int) Configuration::get('JRM_TOLERANCE'),
            'showCalc' => (int) Configuration::get('JRM_SHOW_CALC'),
            'showAssistant' => (int) Configuration::get('JRM_SHOW_ASSISTANT'),
            'hideNative' => (int) Configuration::get('JRM_HIDE_NATIVE'),
            'fab' => in_array(Configuration::get('JRM_FAB'), ['right', 'left'], true) ? Configuration::get('JRM_FAB') : '',
            'texts' => [
                'assistant' => (string) Configuration::get('JRM_ASSISTANT_NAME'),
                'ask' => (string) Configuration::get('JRM_ASK_LABEL'),
                'greeting' => (string) Configuration::get('JRM_GREETING'),
                'phones' => (string) Configuration::get('JRM_PHONES'),
            ],
            'shipping' => $shipping,
            'ship' => $this->shipInfo(),
            'currency' => $this->context->currency->iso_code,
            'locale' => str_replace('_', '-', $locale),
            'api' => $this->context->link->getModuleLink($this->name, 'api', [], true),
            'cartUrl' => $this->context->link->getPageLink('cart', true),
            'token' => Tools::getToken(false),
        ];
    }

    protected function renderMount($idProduct, $place)
    {
        if (self::$mounted && !Tools::getValue('ajax')) {
            return '';
        }
        $cfg = JrmData::getProductConfig($idProduct, true);
        if ($cfg && JrmData::getSizes($idProduct)) {
            self::$mounted = true;

            return '<div class="jrm-mount" data-jrm-mount="' . $this->h($place) . '"></div>';
        }
        $pieces = JrmData::findPiecesProductForKilo($idProduct);
        if ($pieces && Validate::isLoadedObject($p = new Product($pieces, false, (int) $this->context->language->id)) && $p->active) {
            self::$mounted = true;
            $cfgP = JrmData::getProductConfig($pieces, true);
            $profile = $cfgP ? JrmData::getProfile($cfgP['id_profile']) : null;
            $this->context->smarty->assign([
                'jrm_kilo_url' => $this->context->link->getProductLink($p),
                'jrm_kilo_name' => $p->name,
                'jrm_kilo_plural' => $profile ? $profile['plural'] : 'piezas',
            ]);

            return $this->display(__FILE__, 'views/templates/hook/kilo_link.tpl');
        }

        return '';
    }

    public function hookDisplayProductAdditionalInfo($params)
    {
        $id = isset($params['product']['id_product']) ? (int) $params['product']['id_product'] : (int) Tools::getValue('id_product');

        return $id ? $this->renderMount($id, 'additional') : '';
    }

    /** Hook propio para colocar el selector donde quieras en la plantilla: {hook h='displayJosraMostrador'} */
    public function hookDisplayJosraMostrador($params)
    {
        $id = isset($params['product']['id_product']) ? (int) $params['product']['id_product'] : (int) Tools::getValue('id_product');
        if (!$id) {
            return '';
        }
        self::$mounted = false;

        return $this->renderMount($id, 'custom');
    }

    public function hookActionCartSave($params)
    {
        if (JrmCatalog::$busy) {
            return;
        }
        $cart = (isset($params['cart']) && $params['cart'] instanceof Cart) ? $params['cart'] : $this->context->cart;
        if ($cart instanceof Cart && Validate::isLoadedObject($cart)) {
            try {
                JrmCatalog::syncVacuum($cart);
            } catch (Exception $e) {
                PrestaShopLogger::addLog('josramostrador: no se ha podido ajustar el envasado al vacío del carrito ' . (int) $cart->id . ': ' . $e->getMessage(), 2);
            }
        }
    }
}
