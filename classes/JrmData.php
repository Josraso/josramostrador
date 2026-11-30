<?php
/**
 * josramostrador - datos del módulo: tablas, entidades y lecturas.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JrmData
{
    /**
     * Definición de las entidades que se editan desde la configuración.
     * type: text | textarea | int | float | bool | profile | product
     */
    public static function entities()
    {
        return [
            'profile' => [
                'table' => 'josramostrador_profile',
                'key' => 'id_profile',
                'order' => 'name ASC',
                'fields' => [
                    'name' => ['type' => 'text', 'label' => 'Corte', 'required' => true, 'list' => true, 'hint' => 'Nombre interno del corte: Chuletón, Entrecot...'],
                    'singular' => ['type' => 'text', 'label' => 'Pieza en singular', 'required' => true, 'list' => true],
                    'plural' => ['type' => 'text', 'label' => 'Pieza en plural', 'required' => true],
                    'feminine' => ['type' => 'bool', 'label' => 'La pieza es femenina', 'hint' => 'Para escribir "cada una" en vez de "cada uno" (hamburguesa, chuleta...).'],
                    'sizes' => ['type' => 'text', 'label' => 'Tamaños que se cortan (g)', 'required' => true, 'list' => true, 'hint' => 'Separados por comas. Ej: 800, 1000, 1200'],
                    'size_labels' => ['type' => 'text', 'label' => 'Nombre de cada tamaño', 'hint' => 'Opcional, en el mismo orden. Ej: Fino, Normal, Grueso'],
                    'has_bone' => ['type' => 'bool', 'label' => 'Lleva hueso', 'list' => true],
                    'yield_pct' => ['type' => 'int', 'label' => '% de carne aprovechable', 'default' => 100, 'list' => true, 'hint' => 'Sin hueso = 100. Chuletón con hueso, unos 75.'],
                    'margin_g' => ['type' => 'int', 'label' => 'Gramos de más por pieza (envío)', 'default' => 50, 'list' => true, 'hint' => 'Solo para el peso de envío. El precio es exacto: €/kg × peso anunciado.'],
                    'size_persons' => ['type' => 'text', 'label' => 'Para cuántas personas da cada tamaño', 'list' => true, 'hint' => 'Lo que diga el carnicero, en el mismo orden que los tamaños. Ej: 1, 2, 3. Para medias usa punto: 0.5, 1.5. Si lo rellenas, manda sobre los gramos por adulto.'],
                    'g_person' => ['type' => 'int', 'label' => 'Gramos de carne por adulto (comida normal)', 'default' => 250, 'list' => true, 'hint' => 'Solo se usa en los tamaños que no tienen "para cuántas personas". Si los tienes todos, se calcula solo.'],
                    'tip_brasa' => ['type' => 'textarea', 'label' => 'Consejo: a la brasa'],
                    'tip_plancha' => ['type' => 'textarea', 'label' => 'Consejo: a la plancha'],
                    'tip_sarten' => ['type' => 'textarea', 'label' => 'Consejo: en sartén'],
                    'tip_horno' => ['type' => 'textarea', 'label' => 'Consejo: al horno'],
                    'notes' => ['type' => 'textarea', 'label' => 'Observaciones del carnicero'],
                ],
            ],
            'occasion' => [
                'table' => 'josramostrador_occasion',
                'key' => 'id_occasion',
                'order' => 'position ASC, id_occasion ASC',
                'fields' => [
                    'name' => ['type' => 'text', 'label' => 'Ocasión', 'required' => true, 'list' => true],
                    'multiplier' => ['type' => 'float', 'label' => 'Multiplicador', 'default' => 1, 'list' => true, 'hint' => '1,2 = un 20 % más que en una comida normal.'],
                    'active' => ['type' => 'bool', 'label' => 'Se usa', 'default' => 1, 'list' => true],
                    'position' => ['type' => 'int', 'label' => 'Orden', 'default' => 0, 'list' => true],
                ],
            ],
            'product' => [
                'table' => 'josramostrador_product',
                'key' => 'id_jrm_product',
                'order' => 'id_jrm_product ASC',
                'fields' => [
                    'id_product' => ['type' => 'product', 'label' => 'Producto (ID en la tienda)', 'required' => true, 'list' => true, 'hint' => 'El producto que se vende por piezas.'],
                    'id_profile' => ['type' => 'profile', 'label' => 'Corte', 'required' => true, 'list' => true],
                    'sizes' => ['type' => 'text', 'label' => 'Tamaños que vende este producto (g)', 'required' => true, 'list' => true, 'hint' => 'Separados por comas. Pueden ser solo algunos de los del corte.'],
                    'price_kg' => ['type' => 'float', 'label' => 'Precio por kilo (€, IVA incluido)', 'required' => true, 'list' => true],
                    'vacuum' => ['type' => 'bool', 'label' => 'Ofrece envasado al vacío', 'default' => 1, 'list' => true],
                    'quick_qty' => ['type' => 'text', 'label' => 'Cantidades rápidas (piezas)', 'default' => '1, 2, 4, 6', 'hint' => 'Botones de atajo en la ficha.'],
                    'info' => ['type' => 'textarea', 'label' => 'Lo que hay que saber de este producto', 'hint' => 'Raza, maduración, origen... Lo cuenta el asistente.'],
                    'kilo_products' => ['type' => 'text', 'label' => 'Productos por kilos que enlazan aquí (IDs)', 'hint' => 'En esas fichas sale "¿Prefieres comprarlo por piezas?". Separados por comas.'],
                    'active' => ['type' => 'bool', 'label' => 'Activo en la ficha', 'default' => 1, 'list' => true],
                ],
            ],
            'pack' => [
                'table' => 'josramostrador_pack',
                'key' => 'id_jrm_pack',
                'order' => 'id_product ASC, id_jrm_pack ASC',
                'fields' => [
                    'name' => ['type' => 'text', 'label' => 'Nombre del pack', 'required' => true, 'list' => true, 'hint' => 'Como lo ve el cliente: 2 chuletones de 1 kg'],
                    'id_product' => ['type' => 'product', 'label' => 'Producto (ID)', 'required' => true, 'list' => true],
                    'pieces' => ['type' => 'int', 'label' => 'Nº de piezas', 'required' => true, 'default' => 2, 'list' => true],
                    'size_g' => ['type' => 'int', 'label' => 'Tamaño de cada pieza (g)', 'required' => true, 'list' => true, 'hint' => 'Tiene que ser uno de los tamaños del producto.'],
                    'price' => ['type' => 'float', 'label' => 'Precio del pack (€, IVA incluido)', 'required' => true, 'list' => true],
                    'id_product_pack' => ['type' => 'readonly', 'label' => 'Pack en la tienda (ID)', 'list' => true],
                ],
            ],
            'faq' => [
                'table' => 'josramostrador_faq',
                'key' => 'id_faq',
                'order' => 'id_faq ASC',
                'fields' => [
                    'question' => ['type' => 'text', 'label' => 'Pregunta del cliente', 'required' => true, 'list' => true],
                    'answer' => ['type' => 'textarea', 'label' => 'Respuesta', 'list' => true],
                    'id_profile' => ['type' => 'profile', 'label' => 'Para qué corte', 'allow_all' => true, 'list' => true],
                ],
            ],
        ];
    }

    public static function schema()
    {
        $e = 'ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';
        $p = _DB_PREFIX_;

        return [
            $p . 'josramostrador_profile' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_profile` (
                `id_profile` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(128) NOT NULL DEFAULT \'\',
                `singular` VARCHAR(64) NOT NULL DEFAULT \'\',
                `plural` VARCHAR(64) NOT NULL DEFAULT \'\',
                `feminine` TINYINT(1) NOT NULL DEFAULT 0,
                `sizes` VARCHAR(255) NOT NULL DEFAULT \'\',
                `size_labels` VARCHAR(255) NOT NULL DEFAULT \'\',
                `has_bone` TINYINT(1) NOT NULL DEFAULT 0,
                `yield_pct` INT NOT NULL DEFAULT 100,
                `margin_g` INT NOT NULL DEFAULT 50,
                `g_person` INT NOT NULL DEFAULT 250,
                `size_persons` VARCHAR(255) NOT NULL DEFAULT \'\',
                `tip_brasa` TEXT NULL,
                `tip_plancha` TEXT NULL,
                `tip_sarten` TEXT NULL,
                `tip_horno` TEXT NULL,
                `notes` TEXT NULL,
                PRIMARY KEY (`id_profile`)
            ) ' . $e,
            $p . 'josramostrador_occasion' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_occasion` (
                `id_occasion` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(128) NOT NULL DEFAULT \'\',
                `multiplier` DECIMAL(6,2) NOT NULL DEFAULT 1,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `position` INT NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_occasion`)
            ) ' . $e,
            $p . 'josramostrador_product' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_product` (
                `id_jrm_product` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_product` INT UNSIGNED NOT NULL DEFAULT 0,
                `id_profile` INT UNSIGNED NOT NULL DEFAULT 0,
                `sizes` VARCHAR(255) NOT NULL DEFAULT \'\',
                `price_kg` DECIMAL(12,4) NOT NULL DEFAULT 0,
                `vacuum` TINYINT(1) NOT NULL DEFAULT 1,
                `quick_qty` VARCHAR(64) NOT NULL DEFAULT \'\',
                `info` TEXT NULL,
                `kilo_products` VARCHAR(255) NOT NULL DEFAULT \'\',
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `counter` TINYINT(1) NOT NULL DEFAULT 1,
                `counter_pos` INT NOT NULL DEFAULT 0,
                `counter_img` VARCHAR(64) NOT NULL DEFAULT \'\',
                PRIMARY KEY (`id_jrm_product`),
                UNIQUE KEY `id_product` (`id_product`)
            ) ' . $e,
            $p . 'josramostrador_size' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_size` (
                `id_product` INT UNSIGNED NOT NULL,
                `size_g` INT UNSIGNED NOT NULL,
                `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
                `id_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_product`, `size_g`)
            ) ' . $e,
            $p . 'josramostrador_pack' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_pack` (
                `id_jrm_pack` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_product` INT UNSIGNED NOT NULL DEFAULT 0,
                `name` VARCHAR(128) NOT NULL DEFAULT \'\',
                `pieces` INT UNSIGNED NOT NULL DEFAULT 1,
                `size_g` INT UNSIGNED NOT NULL DEFAULT 0,
                `price` DECIMAL(12,4) NOT NULL DEFAULT 0,
                `id_product_pack` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_jrm_pack`)
            ) ' . $e,
            $p . 'josramostrador_faq' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_faq` (
                `id_faq` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `question` VARCHAR(255) NOT NULL DEFAULT \'\',
                `answer` TEXT NULL,
                `id_profile` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_faq`)
            ) ' . $e,
            $p . 'josramostrador_stat' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_stat` (
                `id_stat` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_product` INT UNSIGNED NOT NULL DEFAULT 0,
                `event` VARCHAR(32) NOT NULL DEFAULT \'\',
                `label` VARCHAR(128) NOT NULL DEFAULT \'\',
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_stat`),
                KEY `date_add` (`date_add`)
            ) ' . $e,
            $p . 'josramostrador_survey' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_survey` (
                `id_survey` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `token` VARCHAR(40) NOT NULL DEFAULT \'\',
                `name` VARCHAR(128) NOT NULL DEFAULT \'\',
                `data` MEDIUMTEXT NULL,
                `done` TINYINT(1) NOT NULL DEFAULT 0,
                `date_add` DATETIME NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_survey`),
                UNIQUE KEY `token` (`token`)
            ) ' . $e,
            $p . 'josramostrador_cart_vac' => 'CREATE TABLE IF NOT EXISTS `' . $p . 'josramostrador_cart_vac` (
                `id_cart` INT UNSIGNED NOT NULL,
                `id_product` INT UNSIGNED NOT NULL,
                `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
                `qty` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_cart`, `id_product`, `id_product_attribute`)
            ) ' . $e,
        ];
    }

    /**
     * Crea lo que falte (tablas y columnas). Se llama al instalar y al abrir la configuración,
     * para que una subida por FTP sin reinstalar deje la tienda bien.
     */
    public static function ensureSchema()
    {
        $db = Db::getInstance();
        $ok = true;
        foreach (self::schema() as $sql) {
            $ok = $db->execute($sql) && $ok;
        }
        // Columnas que podrían faltar en tablas creadas por versiones anteriores
        $cols = [
            'josramostrador_profile' => [
                'feminine' => 'TINYINT(1) NOT NULL DEFAULT 0',
                'size_labels' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
                'size_persons' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
            ],
            'josramostrador_product' => [
                'kilo_products' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
                'counter' => 'TINYINT(1) NOT NULL DEFAULT 1',
                'counter_pos' => 'INT NOT NULL DEFAULT 0',
                'counter_img' => 'VARCHAR(64) NOT NULL DEFAULT \'\'',
            ],
        ];
        foreach ($cols as $table => $defs) {
            $existing = [];
            $rows = $db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . $table . '`');
            foreach ((array) $rows as $r) {
                $existing[$r['Field']] = true;
            }
            foreach ($defs as $col => $def) {
                if (!isset($existing[$col])) {
                    $ok = $db->execute('ALTER TABLE `' . _DB_PREFIX_ . $table . '` ADD `' . $col . '` ' . $def) && $ok;
                }
            }
        }

        return $ok;
    }

    public static function dropSchema()
    {
        $ok = true;
        foreach (array_keys(self::schema()) as $table) {
            $ok = Db::getInstance()->execute('DROP TABLE IF EXISTS `' . bqSQL($table) . '`') && $ok;
        }

        return $ok;
    }

    /** Datos de ejemplo de carnicería, solo si las tablas están vacías */
    public static function seedButcher()
    {
        $db = Db::getInstance();
        if (!(int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'josramostrador_occasion`')) {
            $occ = [
                ['Barbacoa', 1.2, 1], ['Comida normal', 1, 1], ['Cena ligera', 0.8, 1],
                ['Picoteo con más cosas', 0.6, 1], ['Sois de buen comer', 1.4, 1],
                ['Guiso o estofado', 0.9, 0], ['Asado de domingo', 1.1, 0],
            ];
            foreach ($occ as $i => $o) {
                $db->insert('josramostrador_occasion', ['name' => pSQL($o[0]), 'multiplier' => (float) $o[1], 'active' => (int) $o[2], 'position' => $i + 1]);
            }
        }
        if (!(int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'josramostrador_profile`')) {
            $profiles = [
                ['Chuletón', 'chuletón', 'chuletones', 0, '800, 1000, 1200', '', 1, 75, 75, 350,
                    'Sácalo de la nevera una hora antes, brasa fuerte, 4-5 min por lado y sal gorda al final. Reposo 5 min.',
                    'Plancha muy caliente, sin aceite, primero por el lado de la grasa.',
                    'Sartén de hierro bien caliente. Mejor la pieza pequeña.',
                    'Marcar en sartén y 8-10 min a 200 °C.'],
                ['Entrecot', 'entrecot', 'entrecots', 0, '200, 250, 300', 'Fino, Normal, Grueso', 0, 100, 50, 250,
                    'Brasa viva, 2-3 min por lado.', '2 min por lado para que quede jugoso.',
                    'Un poco de mantequilla al final.', 'Mejor a la plancha; al horno se seca.'],
                ['Hamburguesa', 'hamburguesa', 'hamburguesas', 1, '150, 200', '', 0, 100, 50, 200,
                    'Fuego medio, 4 min por lado.', 'Aplástala un poco al principio.', '3-4 min por lado.', '200 °C unos 12 min.'],
            ];
            foreach ($profiles as $p) {
                $db->insert('josramostrador_profile', [
                    'name' => pSQL($p[0]), 'singular' => pSQL($p[1]), 'plural' => pSQL($p[2]), 'feminine' => (int) $p[3],
                    'sizes' => pSQL($p[4]), 'size_labels' => pSQL($p[5]), 'has_bone' => (int) $p[6],
                    'yield_pct' => (int) $p[7], 'margin_g' => (int) $p[8], 'g_person' => (int) $p[9],
                    'tip_brasa' => pSQL($p[10]), 'tip_plancha' => pSQL($p[11]), 'tip_sarten' => pSQL($p[12]), 'tip_horno' => pSQL($p[13]),
                    'notes' => '',
                ]);
            }
        }
    }

    /* ---------------- Lecturas ---------------- */

    public static function getAll($entity)
    {
        $e = self::entities()[$entity];

        return (array) Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . $e['table'] . '` ORDER BY ' . $e['order']);
    }

    public static function getRow($entity, $id)
    {
        $e = self::entities()[$entity];
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . $e['table'] . '` WHERE `' . $e['key'] . '` = ' . (int) $id);

        return $row ?: null;
    }

    public static function getProfile($id)
    {
        return self::getRow('profile', $id);
    }

    public static function getProductConfig($idProduct, $onlyActive = false)
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'josramostrador_product` WHERE `id_product` = ' . (int) $idProduct
            . ($onlyActive ? ' AND `active` = 1' : ''));

        return $row ?: null;
    }

    /** Producto por piezas al que enlaza una ficha por kilos (o null) */
    public static function findPiecesProductForKilo($idKiloProduct)
    {
        $rows = Db::getInstance()->executeS('SELECT `id_product`, `kilo_products` FROM `' . _DB_PREFIX_ . 'josramostrador_product` WHERE `active` = 1 AND `kilo_products` <> \'\'');
        foreach ((array) $rows as $r) {
            if (in_array((int) $idKiloProduct, self::intList($r['kilo_products']), true)) {
                return (int) $r['id_product'];
            }
        }

        return 0;
    }

    public static function getSizes($idProduct)
    {
        $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'josramostrador_size` WHERE `id_product` = ' . (int) $idProduct . ' ORDER BY `size_g` ASC');
        $out = [];
        foreach ((array) $rows as $r) {
            $out[(int) $r['size_g']] = $r;
        }

        return $out;
    }

    public static function intList($csv)
    {
        $out = [];
        foreach (preg_split('/[,;\s]+/', (string) $csv) as $v) {
            $v = (int) trim($v);
            if ($v > 0 && !in_array($v, $out, true)) {
                $out[] = $v;
            }
        }

        return $out;
    }

    public static function textList($csv)
    {
        $out = [];
        foreach (explode(',', (string) $csv) as $v) {
            $out[] = trim($v);
        }

        return $out;
    }

    /** Nombre del tamaño según el perfil (Fino, Normal, Grueso) o '' */
    public static function sizeLabel($profile, $g)
    {
        $sizes = self::intList($profile['sizes']);
        $labels = self::textList($profile['size_labels']);
        $i = array_search((int) $g, $sizes, true);

        return ($i !== false && isset($labels[$i])) ? $labels[$i] : '';
    }

    /** "1, 2, 2.5" → [1.0, 2.0, 2.5] en el orden de los tamaños (0 = sin decir) */
    public static function personsList($csv)
    {
        $csv = trim((string) $csv);
        if ($csv === '') {
            return [];
        }
        // Con punto y coma, la coma puede ser decimal (1,5; 2; 3). Si no, separa la coma y el decimal va con punto.
        $parts = strpos($csv, ';') !== false ? preg_split('/\s*;\s*/', $csv) : preg_split('/[,\s]+/', $csv);
        $out = [];
        foreach ($parts as $v) {
            $out[] = max(0, (float) str_replace(',', '.', trim($v)));
        }

        return $out;
    }

    /** Lista para guardar: "1, 2, 2.5" */
    public static function personsCsv($csv)
    {
        return implode(', ', array_map(function ($n) {
            return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') ?: '0';
        }, self::personsList($csv)));
    }

    /** [gramos => personas] de un corte, solo los tamaños que tienen número */
    public static function personsMap(array $profile)
    {
        $sizes = self::intList(isset($profile['sizes']) ? $profile['sizes'] : '');
        $persons = self::personsList(isset($profile['size_persons']) ? $profile['size_persons'] : '');
        $map = [];
        foreach ($sizes as $i => $g) {
            if (isset($persons[$i]) && $persons[$i] > 0) {
                $map[$g] = $persons[$i];
            }
        }

        return $map;
    }

    /** Gramos de carne por adulto: los que salen de lo que dijo el carnicero, o los del corte */
    public static function gramsPerPerson(array $profile)
    {
        $map = self::personsMap($profile);
        if (!$map) {
            return max(1, (int) $profile['g_person']);
        }
        $yield = max(1, (int) $profile['yield_pct']) / 100;
        $sum = 0;
        foreach ($map as $g => $n) {
            $sum += $g * $yield / $n;
        }

        return max(1, (int) round($sum / count($map)));
    }

    public static function formatWeight($g)
    {
        $g = (int) $g;
        if ($g >= 1000) {
            $kg = $g / 1000;

            return str_replace('.', ',', rtrim(rtrim(number_format($kg, 2, '.', ''), '0'), '.')) . ' kg';
        }

        return $g . ' g';
    }

    public static function logStat($idProduct, $event, $label = '')
    {
        $allowed = ['view', 'size', 'qty', 'pack', 'vacuum', 'calc', 'chat', 'chat_end', 'add', 'ship', 'kilo_link', 'counter_view', 'counter_add', 'counter_chat'];
        if (!in_array($event, $allowed, true)) {
            return false;
        }

        return Db::getInstance()->insert('josramostrador_stat', [
            'id_product' => (int) $idProduct,
            'event' => pSQL($event),
            'label' => pSQL(Tools::substr((string) $label, 0, 128)),
            'date_add' => date('Y-m-d H:i:s'),
        ]);
    }
}
