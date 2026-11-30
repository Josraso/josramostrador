<?php
/**
 * josramostrador - cuestionario en Excel: exportar lo configurado e importar lo que rellena el comercio.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JrmExcel
{
    /** Preguntas de la hoja Tienda: texto, clave de configuración, tipo, explicación */
    public static function shopQuestions()
    {
        return [
            ['¿Cómo quieres que se llame el asistente de la ficha?', 'JRM_ASSISTANT_NAME', 'text', 'Es el nombre del botón y del chat: "Tu carnicero", "Pregúntale a Pepe"...', 'llame el asistente'],
            ['¿Cómo saluda? (primera frase del asistente)', 'JRM_GREETING', 'text', 'Con el tono de la casa, de tú.', 'saluda'],
            ['Precio del envasado al vacío individual (€ por pieza)', 'JRM_VACUUM_PRICE', 'float', 'Mismo precio para todos los productos.', 'envasado al vac'],
            ['Un niño come como... (fracción de un adulto)', 'JRM_CHILD_FACTOR', 'float', '0,6 = un niño come un 60 % de lo que come un adulto.', 'niño come'],
            ['Tolerancia de peso que anuncias al cliente (± %)', 'JRM_TOLERANCE', 'int', 'Se muestra como "cada pieza pesa entre X e Y".', 'tolerancia'],
            ['¿Hay algún aviso de envío que el cliente deba ver en la ficha?', 'JRM_SHIP_NOTICE', 'text', 'Se muestra junto al cálculo de portes.', 'aviso de env'],
            ['Teléfono o WhatsApp para dudas que el asistente no sepa contestar', 'JRM_PHONES', 'text', 'Se ofrece cuando el asistente no tiene la respuesta.', 'tel'],
        ];
    }

    protected static function profileCols()
    {
        return ['Corte', 'Pieza en singular', 'Pieza en plural', 'Tamaños que cortas (g)', 'Nombre de cada tamaño', '¿Lleva hueso?', '% de carne aprovechable',
            'Gramos de más por pieza', 'Gramos de carne por adulto (comida normal)', 'Consejo: a la brasa', 'Consejo: a la plancha', 'Consejo: en sartén', 'Consejo: al horno', 'Observaciones del carnicero', 'Para cuántas personas da cada tamaño', ];
    }

    protected static function productCols()
    {
        return ['Producto (nombre en la tienda)', 'Referencia', 'Corte', 'Tamaños que vendes de este producto (g)', 'Precio por kilo (€)', '¿Ofreces vacío?', 'Cantidades rápidas (piezas)', 'Lo que hay que saber de este producto', 'ID en la tienda'];
    }

    /* ---------------- Exportar ---------------- */

    public static function export()
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $yesno = function ($v) {
            return (int) $v ? 'Sí' : 'No';
        };
        $d = ['shop' => [], 'profiles' => [], 'occasions' => [], 'products' => [], 'packs' => [], 'faq' => []];
        foreach (self::shopQuestions() as $q) {
            $v = Configuration::get($q[1]);
            $d['shop'][$q[1]] = $q[2] === 'text' ? (string) $v : (float) $v;
        }
        foreach (JrmData::getAll('profile') as $p) {
            $d['profiles'][] = [$p['name'], $p['singular'], $p['plural'], $p['sizes'], $p['size_labels'], $yesno($p['has_bone']), (int) $p['yield_pct'], (int) $p['margin_g'], (int) $p['g_person'],
                $p['tip_brasa'], $p['tip_plancha'], $p['tip_sarten'], $p['tip_horno'], $p['notes'], str_replace(['.', ', '], [',', '; '], (string) $p['size_persons']), ];
        }
        foreach (JrmData::getAll('occasion') as $o) {
            $d['occasions'][] = [$o['name'], (float) $o['multiplier'], $yesno($o['active'])];
        }
        $profiles = [];
        foreach (JrmData::getAll('profile') as $p) {
            $profiles[(int) $p['id_profile']] = $p['name'];
        }
        foreach (JrmData::getAll('product') as $p) {
            $d['products'][] = [Product::getProductName((int) $p['id_product'], null, $idLang), (string) Db::getInstance()->getValue('SELECT `reference` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int) $p['id_product']),
                isset($profiles[(int) $p['id_profile']]) ? $profiles[(int) $p['id_profile']] : '', $p['sizes'], (float) $p['price_kg'], $yesno($p['vacuum']), $p['quick_qty'], $p['info'], (int) $p['id_product'], ];
        }
        foreach (JrmData::getAll('pack') as $p) {
            $d['packs'][] = [$p['name'], Product::getProductName((int) $p['id_product'], null, $idLang), (int) $p['pieces'], (int) $p['size_g'], (float) $p['price'], '', ''];
        }
        foreach (JrmData::getAll('faq') as $f) {
            $d['faq'][] = [$f['question'], (string) $f['answer'], (int) $f['id_profile'] && isset($profiles[(int) $f['id_profile']]) ? $profiles[(int) $f['id_profile']] : 'Todos'];
        }

        return self::writeBook($d);
    }

    /** Escribe el cuestionario con el formato de siempre a partir de las filas de cada hoja */
    public static function writeBook(array $d)
    {
        $sheets = [];
        $rows = [1 => ['Cuestionario de josramostrador'], 2 => ['Rellena las celdas amarillas y súbelo en la pestaña Excel del módulo. Pesos en gramos, precios en euros con IVA.'], 4 => ['Pregunta', 'Tu respuesta', 'Explicación']];
        $r = 5;
        foreach (self::shopQuestions() as $q) {
            $rows[$r++] = [$q[0], isset($d['shop'][$q[1]]) ? $d['shop'][$q[1]] : '', $q[3]];
        }
        $sheets['Tienda'] = ['rows' => $rows, 'widths' => [58, 42, 60], 'header' => 4, 'title' => 1, 'fill' => [2]];

        $table = function ($title, $help, array $cols, array $data) {
            $rows = [1 => [$title], 2 => [$help], 4 => $cols];
            $r = 5;
            foreach ($data as $row) {
                $rows[$r++] = array_values($row);
            }

            return $rows;
        };
        $sheets['Cortes'] = ['rows' => $table('Cortes (perfiles)', 'Una fila por cada tipo de corte. Vale para todos los productos de ese corte.', self::profileCols(), $d['profiles']),
            'widths' => [16, 14, 14, 18, 20, 10, 12, 12, 16, 36, 30, 30, 30, 34, 24], 'header' => 4, 'title' => 1, ];
        $sheets['Ocasiones'] = ['rows' => $table('Ocasiones', 'El multiplicador ajusta los gramos por adulto: 1,2 = un 20 % más que en una comida normal.', ['Ocasión', 'Multiplicador', '¿La usas?'], $d['occasions']),
            'widths' => [30, 14, 12], 'header' => 4, 'title' => 1, ];
        $sheets['Productos'] = ['rows' => $table('Productos', 'Los productos que se venden por piezas. El corte tiene que ser uno de la hoja Cortes.', self::productCols(), $d['products']),
            'widths' => [32, 14, 16, 22, 14, 12, 16, 44, 12], 'header' => 4, 'title' => 1, ];
        $sheets['Packs'] = ['rows' => $table('Packs comerciales', 'Ofertas cerradas con precio propio: "2 chuletones de 1 kg", "10 entrecots de 200 g".',
            ['Nombre del pack (como lo ve el cliente)', 'Producto', 'Nº de piezas', 'Tamaño de cada pieza (g)', 'Precio del pack (€)', 'Foto (nombre del archivo)', 'Notas'], $d['packs']),
            'widths' => [34, 30, 12, 16, 16, 24, 30], 'header' => 4, 'title' => 1, ];
        $sheets['Preguntas frecuentes'] = ['rows' => $table('Preguntas frecuentes', 'Lo que más te preguntan los clientes y cómo lo contestas. El asistente lo usa tal cual.',
            ['Pregunta del cliente', 'Tu respuesta', '¿Para qué corte? (o Todos)'], $d['faq']),
            'widths' => [50, 70, 22], 'header' => 4, 'title' => 1, ];

        $tmp = tempnam(_PS_CACHE_DIR_, 'jrm');
        @unlink($tmp);
        $file = $tmp . '.xlsx';
        JrmXlsx::write($file, $sheets);

        return $file;
    }

    /**
     * Pasa las respuestas del cuestionario web al mismo Excel. Lo que el carnicero no ha contestado
     * se deja vacío, y el importador lo salta.
     */
    public static function surveyBook(array $s)
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $num = function ($v) {
            return is_numeric($v) ? (float) $v : (float) str_replace(',', '.', (string) $v);
        };
        $txt = function ($v) {
            return trim(strip_tags((string) $v));
        };
        $d = ['shop' => [], 'profiles' => [], 'occasions' => [], 'products' => [], 'packs' => [], 'faq' => []];
        $shop = isset($s['shop']) && is_array($s['shop']) ? $s['shop'] : [];
        if (!empty($shop['phones'])) {
            $d['shop']['JRM_PHONES'] = $txt($shop['phones']);
        }
        if (isset($shop['vacPrice']) && $num($shop['vacPrice']) > 0) {
            $d['shop']['JRM_VACUUM_PRICE'] = $num($shop['vacPrice']);
        }
        if (isset($shop['tolerance']) && (int) $shop['tolerance'] > 0) {
            $d['shop']['JRM_TOLERANCE'] = (int) $shop['tolerance'];
        }
        if (!empty($shop['notice'])) {
            $d['shop']['JRM_SHIP_NOTICE'] = $txt($shop['notice']);
        }
        if (isset($s['child']) && $num($s['child']) > 0) {
            $d['shop']['JRM_CHILD_FACTOR'] = $num($s['child']);
        }

        foreach ((isset($s['meats']) && is_array($s['meats']) ? $s['meats'] : []) as $m) {
            $name = $txt(isset($m['name']) ? $m['name'] : '');
            if ($name === '') {
                continue;
            }
            $sizes = [];
            foreach ((isset($m['sizes']) && is_array($m['sizes']) ? $m['sizes'] : []) as $z) {
                if (isset($z['mode']) && $z['mode'] === 'g') {
                    $g = isset($z['g']) ? (int) round($num($z['g'])) : 0;
                } else {
                    // "De 1 kg saco 4": cada pieza pesa 1000 / 4, redondeado a 5 g
                    $ref = isset($z['ref']) && $num($z['ref']) > 0 ? $num($z['ref']) : 1000;
                    $n = isset($z['n']) ? max(1, (int) $z['n']) : 1;
                    $g = (int) (round($ref / $n / 5) * 5);
                }
                if ($g > 0) {
                    $sizes[$g] = $txt(isset($z['label']) ? $z['label'] : '');
                }
            }
            ksort($sizes);
            $labels = array_values($sizes);
            $hasLabels = count(array_filter($labels, 'strlen')) > 0;
            $tips = isset($m['tips']) && is_array($m['tips']) ? $m['tips'] : [];
            $singular = $txt(isset($m['singular']) ? $m['singular'] : '');
            $bone = !empty($m['bone']);
            // Para cuántos da cada tamaño, como lo dijo el carnicero
            $yield = $bone ? max(1, min(100, 100 - (int) (isset($m['bonePct']) ? $m['bonePct'] : 0))) : 100;
            $persons = [];
            $gSum = 0;
            foreach (array_keys($sizes) as $g) {
                $n = isset($m['persons'][$g]) ? $num($m['persons'][$g]) : (isset($m['persons'][(string) $g]) ? $num($m['persons'][(string) $g]) : 0);
                $persons[] = $n > 0 ? str_replace('.', ',', (string) round($n, 2)) : '';
                if ($n > 0) {
                    $gSum += $g * $yield / 100 / $n;
                }
            }
            $nPersons = count(array_filter($persons, 'strlen'));
            $gPerson = $nPersons ? (int) round($gSum / $nPersons) : (isset($m['gPerson']) ? (int) $m['gPerson'] : '');
            $d['profiles'][] = [
                $name, $singular, $txt(isset($m['plural']) ? $m['plural'] : ''),
                implode(', ', array_keys($sizes)), $hasLabels ? implode(', ', $labels) : '',
                $bone ? 'Sí' : 'No',
                $yield,
                isset($m['margin']) ? (int) $m['margin'] : '',
                $gPerson,
                $txt(isset($tips['brasa']) ? $tips['brasa'] : ''), $txt(isset($tips['plancha']) ? $tips['plancha'] : ''),
                $txt(isset($tips['sarten']) ? $tips['sarten'] : ''), $txt(isset($tips['horno']) ? $tips['horno'] : ''),
                $txt(isset($m['notes']) ? $m['notes'] : ''),
                $nPersons ? implode('; ', $persons) : '',
            ];
            $idProduct = isset($m['idProduct']) ? (int) $m['idProduct'] : 0;
            $productName = $idProduct ? (string) Product::getProductName($idProduct, null, $idLang) : '';
            if ($productName === '') {
                $productName = $name;
                $idProduct = 0;
            }
            // Otras formas de hacerlo que no tienen columna propia: van con lo que debe saber el cliente
            $info = $txt(isset($m['info']) ? $m['info'] : '');
            foreach ((isset($m['more']) && is_array($m['more']) ? $m['more'] : []) as $way) {
                $wn = $txt(isset($way['n']) ? $way['n'] : '');
                $wt = $txt(isset($way['t']) ? $way['t'] : '');
                if ($wn !== '' && $wt !== '') {
                    $info .= ($info !== '' ? "\n" : '') . $wn . ': ' . $wt;
                }
            }
            $price = isset($m['price']) ? $num($m['price']) : 0;
            $d['products'][] = [$productName, '', $name, implode(', ', array_keys($sizes)), $price > 0 ? $price : '',
                isset($m['vac']) ? (!empty($m['vac']) ? 'Sí' : 'No') : '', '', $info, $idProduct ?: '', ];
            foreach ((isset($m['packs']) && is_array($m['packs']) ? $m['packs'] : []) as $pk) {
                $pieces = isset($pk['pieces']) ? (int) $pk['pieces'] : 0;
                $g = isset($pk['g']) ? (int) $pk['g'] : 0;
                $pp = isset($pk['price']) ? $num($pk['price']) : 0;
                if ($pieces > 0 && $g > 0 && $pp > 0) {
                    $plural = $txt(isset($m['plural']) ? $m['plural'] : '') ?: Tools::strtolower($name);
                    $d['packs'][] = [$pieces . ' ' . ($pieces === 1 ? ($singular ?: Tools::strtolower($name)) : $plural) . ' de ' . JrmData::formatWeight($g), $productName, $pieces, $g, $pp, '', ''];
                }
            }
        }
        foreach ((isset($s['occ']) && is_array($s['occ']) ? $s['occ'] : []) as $o) {
            if (!empty($o['name'])) {
                $m = isset($o['m']) ? $num($o['m']) : 1;
                $d['occasions'][] = [$txt($o['name']), $m > 0 ? $m : 1, !empty($o['off']) ? 'No' : 'Sí'];
            }
        }
        foreach ((isset($s['faq']) && is_array($s['faq']) ? $s['faq'] : []) as $f) {
            if (!empty($f['q'])) {
                $d['faq'][] = [$txt($f['q']), $txt(isset($f['a']) ? $f['a'] : ''), 'Todos'];
            }
        }

        return self::writeBook($d);
    }

    /* ---------------- Importar ---------------- */

    protected static function num($v)
    {
        $v = str_replace(['€', '%', ' ', "\xC2\xA0"], '', (string) $v);
        if (strpos($v, ',') !== false && strpos($v, '.') !== false) {
            $v = str_replace('.', '', $v);
        }

        return (float) str_replace(',', '.', $v);
    }

    protected static function yes($v)
    {
        $v = Tools::strtolower(trim((string) $v));

        return in_array($v, ['sí', 'si', 's', 'yes', '1', 'x', 'true', 'verdadero'], true);
    }

    protected static function clean($v)
    {
        $v = trim((string) $v);

        return preg_match('/^EJEMPLO\b/iu', $v) ? '' : $v;
    }

    protected static function norm($s)
    {
        $s = Tools::strtolower(trim((string) $s));

        return preg_replace('/\s+/u', ' ', $s);
    }

    /** Filas de datos debajo de la cabecera cuya primera celda es $first */
    protected static function tableRows(array $sheet, $first)
    {
        $start = 0;
        foreach ($sheet as $rn => $cells) {
            if (isset($cells[1]) && self::norm($cells[1]) === self::norm($first)) {
                $start = $rn;
                break;
            }
        }
        if (!$start) {
            return null;
        }
        $out = [];
        foreach ($sheet as $rn => $cells) {
            if ($rn > $start && isset($cells[1]) && trim($cells[1]) !== '') {
                $out[$rn] = $cells;
            }
        }

        return $out;
    }

    protected static function cell($cells, $col)
    {
        return isset($cells[$col]) ? trim($cells[$col]) : '';
    }

    protected static function findSheet(array $book, $name)
    {
        foreach ($book as $n => $rows) {
            if (self::norm($n) === self::norm($name)) {
                return $rows;
            }
        }

        return null;
    }

    public static function findProduct($name, $reference = '')
    {
        $db = Db::getInstance();
        if ($reference !== '') {
            $id = (int) $db->getValue('SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product` WHERE `reference` = \'' . pSQL($reference) . '\'');
            if ($id) {
                return $id;
            }
        }
        if ($name === '') {
            return 0;
        }

        return (int) $db->getValue('SELECT pl.`id_product` FROM `' . _DB_PREFIX_ . 'product_lang` pl
            INNER JOIN `' . _DB_PREFIX_ . 'product` p ON (p.`id_product` = pl.`id_product`)
            WHERE pl.`id_lang` = ' . (int) Configuration::get('PS_LANG_DEFAULT') . ' AND LOWER(pl.`name`) = \'' . pSQL(Tools::strtolower($name)) . '\'
            AND p.`reference` <> \'JRM-VACIO\' AND p.`cache_is_pack` = 0
            ORDER BY pl.`id_product` DESC');
    }


    /* ---------------- Plan de importación (vista previa) ---------------- */

    protected $plan = [];
    protected $dry = true;

    protected function add($sheet, $name, $action, array $changes = [], $note = '')
    {
        $this->plan[] = ['sheet' => $sheet, 'name' => $name, 'action' => $action, 'changes' => $changes, 'note' => $note];
    }

    protected static function same($a, $b)
    {
        if (is_numeric($a) && is_numeric($b)) {
            return abs((float) $a - (float) $b) < 0.00001;
        }

        return trim((string) $a) === trim((string) $b);
    }

    protected static function show($v, $type)
    {
        if ($type === 'bool') {
            return (int) $v ? 'Sí' : 'No';
        }
        if ($type === 'float') {
            return rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
        }
        $v = trim(strip_tags((string) $v));

        return Tools::strlen($v) > 70 ? Tools::substr($v, 0, 70) . '…' : $v;
    }

    /**
     * Crea o actualiza una fila de una entidad buscando por $matchCol. En modo vista previa solo apunta lo que haría.
     * $data lleva los valores sin escapar.
     */
    protected function upsert($entity, $sheet, $matchCol, $matchVal, array $data, $where = null)
    {
        $def = JrmData::entities()[$entity];
        $db = Db::getInstance();
        $row = $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . $def['table'] . '` WHERE ' . ($where ?: 'LOWER(`' . bqSQL($matchCol) . '`) = \'' . pSQL(Tools::strtolower($matchVal)) . '\''));
        $changes = [];
        foreach ($data as $k => $v) {
            $type = isset($def['fields'][$k]) ? $def['fields'][$k]['type'] : 'text';
            $label = isset($def['fields'][$k]) ? $def['fields'][$k]['label'] : $k;
            $old = $row ? $row[$k] : null;
            if (!$row || !self::same($old, $v)) {
                $changes[$label] = [$row ? self::show($old, $type) : '', self::show($v, $type)];
            }
        }
        if ($row && !$changes) {
            $this->add($sheet, $matchVal, 'same');

            return [(int) $row[$def['key']], false];
        }
        if (!$row) {
            $changes = array_filter($changes, function ($ch) {
                return $ch[1] !== '' && $ch[1] !== '0' && $ch[1] !== 'No';
            });
        }
        $this->add($sheet, $matchVal, $row ? 'update' : 'new', $changes);
        if ($this->dry) {
            return [$row ? (int) $row[$def['key']] : 0, !$row];
        }
        $esc = [];
        foreach ($data as $k => $v) {
            $esc[$k] = is_string($v) ? pSQL($v) : $v;
        }
        if ($row) {
            $db->update($def['table'], $esc, '`' . $def['key'] . '` = ' . (int) $row[$def['key']]);

            return [(int) $row[$def['key']], false];
        }
        $db->insert($def['table'], $esc);

        return [(int) $db->Insert_ID(), true];
    }

    /** Lee el Excel y devuelve lo que se va a importar, sin tocar nada */
    public static function preview($file)
    {
        $i = new self();
        $i->dry = true;
        $i->run($file);

        return $i->plan;
    }

    /** Importa de verdad. Devuelve el mismo plan con lo hecho. */
    public static function import($file)
    {
        $i = new self();
        $i->dry = false;
        $i->run($file);

        return $i->plan;
    }

    protected function productIdByName($name)
    {
        return (int) Db::getInstance()->getValue('SELECT jp.`id_product` FROM `' . _DB_PREFIX_ . 'josramostrador_product` jp
            INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = jp.`id_product` AND pl.`id_lang` = ' . (int) Configuration::get('PS_LANG_DEFAULT') . ')
            WHERE LOWER(pl.`name`) = \'' . pSQL(Tools::strtolower(trim($name))) . '\'');
    }

    protected function run($file)
    {
        $book = JrmXlsx::read($file);
        $found = false;

        // Tienda
        $sheet = self::findSheet($book, 'Tienda');
        if ($sheet) {
            $found = true;
            foreach ($sheet as $cells) {
                $q = self::norm(self::cell($cells, 1));
                $a = self::cell($cells, 2);
                if ($q === '' || $a === '') {
                    continue;
                }
                foreach (self::shopQuestions() as $def) {
                    if (strpos($q, self::norm($def[4])) !== false && strpos($q, 'no ofreces') === false && strpos($q, 'probar') === false) {
                        $val = $def[2] === 'text' ? $a : ($def[2] === 'int' ? (int) self::num($a) : self::num($a));
                        $old = Configuration::get($def[1]);
                        if (self::same($old, $val)) {
                            $this->add('Tienda', $def[0], 'same');
                        } else {
                            $this->add('Tienda', $def[0], 'update', ['Respuesta' => [self::show($old, 'text'), self::show($val, 'text')]]);
                            if (!$this->dry) {
                                Configuration::updateValue($def[1], $val);
                                if ($def[1] === 'JRM_VACUUM_PRICE') {
                                    JrmCatalog::updateVacuumPrice();
                                }
                            }
                        }
                        break;
                    }
                }
            }
        }

        // Cortes
        $profiles = [];
        foreach (JrmData::getAll('profile') as $p) {
            $profiles[self::norm($p['name'])] = (int) $p['id_profile'];
        }
        $sheet = self::findSheet($book, 'Cortes');
        $rows = $sheet ? self::tableRows($sheet, 'Corte') : null;
        $changedProfiles = [];
        if ($rows !== null) {
            $found = true;
            foreach ($rows as $rn => $c) {
                $name = self::cell($c, 1);
                $sizes = implode(', ', JrmData::intList(self::cell($c, 4)));
                $singular = self::cell($c, 2) ?: Tools::strtolower($name);
                if ($sizes === '') {
                    $this->add('Cortes', $name, 'skip', [], 'Fila ' . $rn . ': faltan los tamaños en gramos.');
                    continue;
                }
                $data = [
                    'name' => $name,
                    'singular' => $singular,
                    'plural' => self::cell($c, 3) ?: $singular . 's',
                    'feminine' => (int) preg_match('/a$/u', Tools::strtolower($singular)),
                    'sizes' => $sizes,
                    'size_labels' => self::cell($c, 5),
                    'has_bone' => (int) self::yes(self::cell($c, 6)),
                    'yield_pct' => self::cell($c, 7) !== '' ? max(1, min(100, (int) self::num(self::cell($c, 7)))) : 100,
                    'margin_g' => self::cell($c, 8) !== '' ? max(0, (int) self::num(self::cell($c, 8))) : 50,
                    'g_person' => self::cell($c, 9) !== '' ? max(1, (int) self::num(self::cell($c, 9))) : 250,
                    'tip_brasa' => self::clean(self::cell($c, 10)),
                    'tip_plancha' => self::clean(self::cell($c, 11)),
                    'tip_sarten' => self::clean(self::cell($c, 12)),
                    'tip_horno' => self::clean(self::cell($c, 13)),
                    'notes' => self::clean(self::cell($c, 14)),
                ];
                if (self::cell($c, 15) !== '') {
                    $data['size_persons'] = JrmData::personsCsv(self::cell($c, 15));
                }
                $before = count($this->plan);
                list($id) = $this->upsert('profile', 'Cortes', 'name', $name, $data);
                if ($id) {
                    $profiles[self::norm($name)] = $id;
                    if ($this->plan[$before]['action'] === 'update') {
                        $changedProfiles[$id] = true;
                    }
                } else {
                    $profiles[self::norm($name)] = -1; // nuevo, en vista previa
                }
            }
        }

        // Ocasiones
        $sheet = self::findSheet($book, 'Ocasiones');
        $rows = $sheet ? self::tableRows($sheet, 'Ocasión') : null;
        if ($rows !== null) {
            $found = true;
            $pos = 0;
            foreach ($rows as $c) {
                $name = self::cell($c, 1);
                $m = self::num(self::cell($c, 2));
                $this->upsert('occasion', 'Ocasiones', 'name', $name, [
                    'name' => $name,
                    'multiplier' => $m > 0 ? $m : 1,
                    'active' => self::cell($c, 3) === '' ? 1 : (int) self::yes(self::cell($c, 3)),
                    'position' => ++$pos,
                ]);
            }
        }

        // Productos: solo los que ya están elegidos en la pestaña Productos
        $sheet = self::findSheet($book, 'Productos');
        $rows = $sheet ? self::tableRows($sheet, 'Producto (nombre en la tienda)') : null;
        $resync = [];
        if ($rows !== null) {
            $found = true;
            foreach ($rows as $rn => $c) {
                $name = self::cell($c, 1);
                $idProduct = (int) self::cell($c, 9);
                if (!$idProduct || !JrmData::getProductConfig($idProduct)) {
                    $idProduct = $this->productIdByName($name);
                }
                if (!$idProduct) {
                    $this->add('Productos', $name, 'skip', [], 'No está en la pestaña Productos del módulo. Crea el producto en PrestaShop, elígelo allí y vuelve a subir el Excel.');
                    continue;
                }
                $data = [];
                $profileName = self::norm(self::cell($c, 3));
                if ($profileName !== '') {
                    if (!isset($profiles[$profileName])) {
                        $this->add('Productos', $name, 'skip', [], 'Fila ' . $rn . ': el corte "' . self::cell($c, 3) . '" no está en la hoja Cortes ni en el módulo.');
                        continue;
                    }
                    if ($profiles[$profileName] > 0) {
                        $data['id_profile'] = $profiles[$profileName];
                    }
                }
                $sizes = JrmData::intList(self::cell($c, 4));
                if ($sizes) {
                    sort($sizes);
                    $data['sizes'] = implode(', ', $sizes);
                }
                $priceKg = self::num(self::cell($c, 5));
                if ($priceKg > 0) {
                    $data['price_kg'] = $priceKg;
                }
                if (self::cell($c, 6) !== '') {
                    $data['vacuum'] = (int) self::yes(self::cell($c, 6));
                }
                $quick = implode(', ', JrmData::intList(self::cell($c, 7)));
                if ($quick !== '') {
                    $data['quick_qty'] = $quick;
                }
                $info = self::clean(self::cell($c, 8));
                if ($info !== '') {
                    $data['info'] = $info;
                }
                $before = count($this->plan);
                $this->upsert('product', 'Productos', 'id_product', $name, $data, '`id_product` = ' . (int) $idProduct);
                if ($this->plan[$before]['action'] === 'update') {
                    $resync[$idProduct] = $name;
                    $this->plan[$before]['note'] = 'Se recalculan sus combinaciones con el nuevo precio o tamaños.';
                }
            }
        }
        // Productos cuyo corte ha cambiado (el margen de envío afecta al peso)
        foreach (array_keys($changedProfiles) as $idProfile) {
            foreach (JrmData::getAll('product') as $p) {
                if ((int) $p['id_profile'] === (int) $idProfile && !isset($resync[(int) $p['id_product']])) {
                    $resync[(int) $p['id_product']] = Product::getProductName((int) $p['id_product']);
                }
            }
        }
        if (!$this->dry) {
            foreach ($resync as $idProduct => $name) {
                if (!JrmData::getSizes($idProduct)) {
                    continue;
                }
                try {
                    JrmCatalog::syncProduct($idProduct);
                } catch (Exception $e) {
                    $this->add('Productos', $name, 'skip', [], $e->getMessage());
                }
            }
        }

        // Packs
        $sheet = self::findSheet($book, 'Packs');
        $rows = $sheet ? self::tableRows($sheet, 'Nombre del pack (como lo ve el cliente)') : null;
        if ($rows !== null) {
            $found = true;
            foreach ($rows as $rn => $c) {
                $name = self::cell($c, 1);
                $idProduct = $this->productIdByName(self::cell($c, 2));
                if (!$idProduct) {
                    $this->add('Packs', $name, 'skip', [], 'El producto "' . self::cell($c, 2) . '" no está en la pestaña Productos del módulo.');
                    continue;
                }
                $pieces = (int) self::num(self::cell($c, 3));
                $size = (int) self::num(self::cell($c, 4));
                $price = self::num(self::cell($c, 5));
                if ($pieces < 1 || $size < 1 || $price <= 0) {
                    $this->add('Packs', $name, 'skip', [], 'Fila ' . $rn . ': faltan piezas, tamaño o precio.');
                    continue;
                }
                $this->upsert('pack', 'Packs', 'name', $name, ['name' => $name, 'id_product' => $idProduct, 'pieces' => $pieces, 'size_g' => $size, 'price' => $price]);
            }
        }

        // Preguntas frecuentes
        $sheet = self::findSheet($book, 'Preguntas frecuentes');
        $rows = $sheet ? self::tableRows($sheet, 'Pregunta del cliente') : null;
        if ($rows !== null) {
            $found = true;
            foreach ($rows as $c) {
                $q = self::cell($c, 1);
                $prof = self::norm(self::cell($c, 3));
                $idProfile = ($prof !== '' && $prof !== 'todos' && isset($profiles[$prof]) && $profiles[$prof] > 0) ? $profiles[$prof] : 0;
                $before = count($this->plan);
                $this->upsert('faq', 'Preguntas frecuentes', 'question', $q, ['question' => $q, 'answer' => self::cell($c, 2), 'id_profile' => $idProfile]);
                if (self::cell($c, 2) === '') {
                    $this->plan[$before]['note'] = 'Sin respuesta: no se enseña en la ficha hasta que la tenga.';
                }
            }
        }

        if (!$found) {
            throw new Exception('El Excel no tiene ninguna de las hojas del cuestionario (Tienda, Cortes, Ocasiones, Productos, Packs, Preguntas frecuentes). Descarga el cuestionario desde esta pestaña y rellena ese.');
        }
    }
}
