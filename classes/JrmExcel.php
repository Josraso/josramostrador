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
            'Gramos de más por pieza', 'Gramos de carne por adulto (comida normal)', 'Consejo: a la brasa', 'Consejo: a la plancha', 'Consejo: en sartén', 'Consejo: al horno', 'Observaciones del carnicero', ];
    }

    protected static function productCols()
    {
        return ['Producto (nombre en la tienda)', 'Referencia', 'Corte', 'Tamaños que vendes de este producto (g)', 'Precio por kilo (€)', '¿Ofreces vacío?', 'Cantidades rápidas (piezas)', 'Lo que hay que saber de este producto', 'ID en la tienda'];
    }

    /* ---------------- Exportar ---------------- */

    public static function export()
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $sheets = [];
        $yesno = function ($v) {
            return (int) $v ? 'Sí' : 'No';
        };

        $rows = [1 => ['Cuestionario de josramostrador'], 2 => ['Rellena las celdas amarillas y súbelo en la pestaña Excel del módulo. Pesos en gramos, precios en euros con IVA.'], 4 => ['Pregunta', 'Tu respuesta', 'Explicación']];
        $r = 5;
        foreach (self::shopQuestions() as $q) {
            $v = Configuration::get($q[1]);
            $rows[$r++] = [$q[0], $q[2] === 'text' ? (string) $v : (float) $v, $q[3]];
        }
        $sheets['Tienda'] = ['rows' => $rows, 'widths' => [58, 42, 60], 'header' => 4, 'title' => 1, 'fill' => [2]];

        $rows = [1 => ['Cortes (perfiles)'], 2 => ['Una fila por cada tipo de corte. Vale para todos los productos de ese corte.'], 4 => self::profileCols()];
        $r = 5;
        foreach (JrmData::getAll('profile') as $p) {
            $rows[$r++] = [$p['name'], $p['singular'], $p['plural'], $p['sizes'], $p['size_labels'], $yesno($p['has_bone']), (int) $p['yield_pct'], (int) $p['margin_g'], (int) $p['g_person'],
                $p['tip_brasa'], $p['tip_plancha'], $p['tip_sarten'], $p['tip_horno'], $p['notes'], ];
        }
        $sheets['Cortes'] = ['rows' => $rows, 'widths' => [16, 14, 14, 18, 20, 10, 12, 12, 16, 36, 30, 30, 30, 34], 'header' => 4, 'title' => 1];

        $rows = [1 => ['Ocasiones'], 2 => ['El multiplicador ajusta los gramos por adulto: 1,2 = un 20 % más que en una comida normal.'], 4 => ['Ocasión', 'Multiplicador', '¿La usas?']];
        $r = 5;
        foreach (JrmData::getAll('occasion') as $o) {
            $rows[$r++] = [$o['name'], (float) $o['multiplier'], $yesno($o['active'])];
        }
        $sheets['Ocasiones'] = ['rows' => $rows, 'widths' => [30, 14, 12], 'header' => 4, 'title' => 1];

        $profiles = [];
        foreach (JrmData::getAll('profile') as $p) {
            $profiles[(int) $p['id_profile']] = $p['name'];
        }
        $rows = [1 => ['Productos'], 2 => ['Los productos que se venden por piezas. El corte tiene que ser uno de la hoja Cortes.'], 4 => self::productCols()];
        $r = 5;
        foreach (JrmData::getAll('product') as $p) {
            $rows[$r++] = [Product::getProductName((int) $p['id_product'], null, $idLang), (string) Db::getInstance()->getValue('SELECT `reference` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int) $p['id_product']),
                isset($profiles[(int) $p['id_profile']]) ? $profiles[(int) $p['id_profile']] : '', $p['sizes'], (float) $p['price_kg'], $yesno($p['vacuum']), $p['quick_qty'], $p['info'], (int) $p['id_product'], ];
        }
        $sheets['Productos'] = ['rows' => $rows, 'widths' => [32, 14, 16, 22, 14, 12, 16, 44, 12], 'header' => 4, 'title' => 1];

        $rows = [1 => ['Packs comerciales'], 2 => ['Ofertas cerradas con precio propio: "2 chuletones de 1 kg", "10 entrecots de 200 g".'], 4 => ['Nombre del pack (como lo ve el cliente)', 'Producto', 'Nº de piezas', 'Tamaño de cada pieza (g)', 'Precio del pack (€)', 'Foto (nombre del archivo)', 'Notas']];
        $r = 5;
        foreach (JrmData::getAll('pack') as $p) {
            $rows[$r++] = [$p['name'], Product::getProductName((int) $p['id_product'], null, $idLang), (int) $p['pieces'], (int) $p['size_g'], (float) $p['price'], '', ''];
        }
        $sheets['Packs'] = ['rows' => $rows, 'widths' => [34, 30, 12, 16, 16, 24, 30], 'header' => 4, 'title' => 1];

        $rows = [1 => ['Preguntas frecuentes'], 2 => ['Lo que más te preguntan los clientes y cómo lo contestas. El asistente lo usa tal cual.'], 4 => ['Pregunta del cliente', 'Tu respuesta', '¿Para qué corte? (o Todos)']];
        $r = 5;
        foreach (JrmData::getAll('faq') as $f) {
            $rows[$r++] = [$f['question'], (string) $f['answer'], (int) $f['id_profile'] && isset($profiles[(int) $f['id_profile']]) ? $profiles[(int) $f['id_profile']] : 'Todos'];
        }
        $sheets['Preguntas frecuentes'] = ['rows' => $rows, 'widths' => [50, 70, 22], 'header' => 4, 'title' => 1];

        $tmp = tempnam(_PS_CACHE_DIR_, 'jrm');
        @unlink($tmp);
        $file = $tmp . '.xlsx';
        JrmXlsx::write($file, $sheets);

        return $file;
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

    protected static function upsert($table, $key, $matchCol, $matchVal, array $data)
    {
        $db = Db::getInstance();
        $id = (int) $db->getValue('SELECT `' . bqSQL($key) . '` FROM `' . _DB_PREFIX_ . bqSQL($table) . '` WHERE LOWER(`' . bqSQL($matchCol) . '`) = \'' . pSQL(Tools::strtolower($matchVal)) . '\'');
        if ($id) {
            $db->update($table, $data, '`' . bqSQL($key) . '` = ' . $id);

            return [$id, false];
        }
        $db->insert($table, $data);

        return [(int) $db->Insert_ID(), true];
    }

    /**
     * Importa el cuestionario. Devuelve ['ok' => [...], 'warn' => [...]].
     */
    public static function import($file, $createMissing = true)
    {
        $book = JrmXlsx::read($file);
        $ok = [];
        $warn = [];
        $db = Db::getInstance();
        $found = false;

        // Tienda
        $sheet = self::findSheet($book, 'Tienda');
        if ($sheet) {
            $found = true;
            $n = 0;
            foreach ($sheet as $cells) {
                $q = self::norm(self::cell($cells, 1));
                $a = self::cell($cells, 2);
                if ($q === '' || $a === '') {
                    continue;
                }
                foreach (self::shopQuestions() as $def) {
                    if (strpos($q, self::norm($def[4])) !== false && strpos($q, 'no ofreces') === false && strpos($q, 'probar') === false) {
                        $val = $def[2] === 'text' ? $a : ($def[2] === 'int' ? (int) self::num($a) : self::num($a));
                        Configuration::updateValue($def[1], $val);
                        ++$n;
                        break;
                    }
                }
            }
            if ($n) {
                $ok[] = 'Tienda: ' . $n . ' respuestas guardadas en Ajustes.';
            }
        }

        // Cortes
        $profiles = [];
        foreach (JrmData::getAll('profile') as $p) {
            $profiles[self::norm($p['name'])] = (int) $p['id_profile'];
        }
        $sheet = self::findSheet($book, 'Cortes');
        $rows = $sheet ? self::tableRows($sheet, 'Corte') : null;
        if ($rows !== null) {
            $found = true;
            $nNew = $nUpd = 0;
            foreach ($rows as $rn => $c) {
                $name = self::cell($c, 1);
                $sizes = implode(', ', JrmData::intList(self::cell($c, 4)));
                $singular = self::cell($c, 2) ?: Tools::strtolower($name);
                if ($sizes === '') {
                    $warn[] = 'Cortes, fila ' . $rn . ' (' . $name . '): faltan los tamaños en gramos. No se ha importado.';
                    continue;
                }
                $data = [
                    'name' => pSQL($name),
                    'singular' => pSQL($singular),
                    'plural' => pSQL(self::cell($c, 3) ?: $singular . 's'),
                    'feminine' => (int) preg_match('/a$/u', Tools::strtolower($singular)),
                    'sizes' => pSQL($sizes),
                    'size_labels' => pSQL(self::cell($c, 5)),
                    'has_bone' => (int) self::yes(self::cell($c, 6)),
                    'yield_pct' => self::cell($c, 7) !== '' ? max(1, min(100, (int) self::num(self::cell($c, 7)))) : 100,
                    'margin_g' => self::cell($c, 8) !== '' ? max(0, (int) self::num(self::cell($c, 8))) : 50,
                    'g_person' => self::cell($c, 9) !== '' ? max(1, (int) self::num(self::cell($c, 9))) : 250,
                    'tip_brasa' => pSQL(self::clean(self::cell($c, 10))),
                    'tip_plancha' => pSQL(self::clean(self::cell($c, 11))),
                    'tip_sarten' => pSQL(self::clean(self::cell($c, 12))),
                    'tip_horno' => pSQL(self::clean(self::cell($c, 13))),
                    'notes' => pSQL(self::clean(self::cell($c, 14))),
                ];
                list($id, $new) = self::upsert('josramostrador_profile', 'id_profile', 'name', $name, $data);
                $profiles[self::norm($name)] = $id;
                $new ? ++$nNew : ++$nUpd;
            }
            $ok[] = 'Cortes: ' . $nNew . ' nuevos y ' . $nUpd . ' actualizados.';
        }

        // Ocasiones
        $sheet = self::findSheet($book, 'Ocasiones');
        $rows = $sheet ? self::tableRows($sheet, 'Ocasión') : null;
        if ($rows !== null) {
            $found = true;
            $i = 0;
            foreach ($rows as $c) {
                $name = self::cell($c, 1);
                $m = self::num(self::cell($c, 2));
                self::upsert('josramostrador_occasion', 'id_occasion', 'name', $name, [
                    'name' => pSQL($name),
                    'multiplier' => $m > 0 ? $m : 1,
                    'active' => self::cell($c, 3) === '' ? 1 : (int) self::yes(self::cell($c, 3)),
                    'position' => ++$i,
                ]);
            }
            $ok[] = 'Ocasiones: ' . $i . ' guardadas.';
        }

        // Productos
        $sheet = self::findSheet($book, 'Productos');
        $rows = $sheet ? self::tableRows($sheet, 'Producto (nombre en la tienda)') : null;
        $productByName = [];
        if ($rows !== null) {
            $found = true;
            foreach ($rows as $rn => $c) {
                $name = self::cell($c, 1);
                $ref = self::cell($c, 2);
                $profileName = self::norm(self::cell($c, 3));
                if (!isset($profiles[$profileName])) {
                    $warn[] = 'Productos, fila ' . $rn . ' (' . $name . '): el corte "' . self::cell($c, 3) . '" no está en la hoja Cortes. No se ha importado.';
                    continue;
                }
                $idProfile = $profiles[$profileName];
                $profile = JrmData::getProfile($idProfile);
                $sizes = JrmData::intList(self::cell($c, 4)) ?: JrmData::intList($profile['sizes']);
                $priceKg = self::num(self::cell($c, 5));
                if ($priceKg <= 0) {
                    $warn[] = 'Productos, fila ' . $rn . ' (' . $name . '): falta el precio por kilo. No se ha importado.';
                    continue;
                }
                $idProduct = (int) self::cell($c, 9);
                if ($idProduct && !Validate::isLoadedObject(new Product($idProduct))) {
                    $idProduct = 0;
                }
                if (!$idProduct) {
                    $idProduct = (int) $db->getValue('SELECT jp.`id_product` FROM `' . _DB_PREFIX_ . 'josramostrador_product` jp
                        INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = jp.`id_product` AND pl.`id_lang` = ' . (int) Configuration::get('PS_LANG_DEFAULT') . ')
                        WHERE LOWER(pl.`name`) = \'' . pSQL(Tools::strtolower($name)) . '\'');
                }
                $existing = false;
                if (!$idProduct) {
                    $idProduct = self::findProduct($name, $ref);
                    $existing = (bool) $idProduct;
                }
                $created = false;
                if (!$idProduct) {
                    if (!$createMissing) {
                        $warn[] = 'Productos, fila ' . $rn . ': "' . $name . '" no existe en la tienda. Créalo o marca "Crear los productos que no existan".';
                        continue;
                    }
                    try {
                        $idProduct = JrmCatalog::createBlankProduct($name, $priceKg, $ref);
                        $created = true;
                    } catch (Exception $e) {
                        $warn[] = 'Productos, fila ' . $rn . ': ' . $e->getMessage();
                        continue;
                    }
                }
                $quick = implode(', ', JrmData::intList(self::cell($c, 7)));
                $data = [
                    'id_product' => (int) $idProduct,
                    'id_profile' => (int) $idProfile,
                    'sizes' => pSQL(implode(', ', $sizes)),
                    'price_kg' => (float) $priceKg,
                    'vacuum' => self::cell($c, 6) === '' ? 1 : (int) self::yes(self::cell($c, 6)),
                    'quick_qty' => pSQL($quick ?: '1, 2, 4, 6'),
                    'info' => pSQL(self::clean(self::cell($c, 8))),
                ];
                $had = JrmData::getProductConfig($idProduct);
                if ($had) {
                    $db->update('josramostrador_product', $data, '`id_product` = ' . (int) $idProduct);
                } else {
                    $data['active'] = 1;
                    $data['kilo_products'] = '';
                    $db->insert('josramostrador_product', $data);
                }
                $productByName[self::norm($name)] = (int) $idProduct;
                if ($created || ($had && JrmData::getSizes($idProduct))) {
                    try {
                        JrmCatalog::syncProduct($idProduct);
                        $ok[] = '"' . $name . '": ' . ($created ? 'creado de cero (desactivado) con sus combinaciones. Ponle foto, categoría y descripción y actívalo.' : 'combinaciones actualizadas.');
                    } catch (Exception $e) {
                        $warn[] = '"' . $name . '": ' . $e->getMessage();
                    }
                } elseif ($existing) {
                    $warn[] = '"' . $name . '" ya existía en la tienda (ID ' . (int) $idProduct . '). Se ha configurado pero no se ha tocado: revísalo en Productos y pulsa "Generar combinaciones" cuando quieras.';
                } else {
                    $ok[] = '"' . $name . '": configurado.';
                }
            }
        }

        // Packs
        $sheet = self::findSheet($book, 'Packs');
        $rows = $sheet ? self::tableRows($sheet, 'Nombre del pack (como lo ve el cliente)') : null;
        if ($rows !== null) {
            $found = true;
            $n = 0;
            foreach ($rows as $rn => $c) {
                $name = self::cell($c, 1);
                $pname = self::norm(self::cell($c, 2));
                $idProduct = isset($productByName[$pname]) ? $productByName[$pname] : 0;
                if (!$idProduct) {
                    $idProduct = (int) $db->getValue('SELECT jp.`id_product` FROM `' . _DB_PREFIX_ . 'josramostrador_product` jp
                        INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = jp.`id_product` AND pl.`id_lang` = ' . (int) Configuration::get('PS_LANG_DEFAULT') . ')
                        WHERE LOWER(pl.`name`) = \'' . pSQL(Tools::strtolower(self::cell($c, 2))) . '\'');
                }
                if (!$idProduct) {
                    $warn[] = 'Packs, fila ' . $rn . ' (' . $name . '): el producto "' . self::cell($c, 2) . '" no está configurado por piezas. No se ha importado.';
                    continue;
                }
                $pieces = (int) self::num(self::cell($c, 3));
                $size = (int) self::num(self::cell($c, 4));
                $price = self::num(self::cell($c, 5));
                if ($pieces < 1 || $size < 1 || $price <= 0) {
                    $warn[] = 'Packs, fila ' . $rn . ' (' . $name . '): faltan piezas, tamaño o precio. No se ha importado.';
                    continue;
                }
                self::upsert('josramostrador_pack', 'id_jrm_pack', 'name', $name, [
                    'name' => pSQL($name), 'id_product' => (int) $idProduct, 'pieces' => $pieces, 'size_g' => $size, 'price' => $price,
                ]);
                ++$n;
            }
            if ($n) {
                $ok[] = 'Packs: ' . $n . ' guardados. Se crean en la tienda con el botón "Crear en la tienda" de la pestaña Packs.';
            }
        }

        // Preguntas frecuentes
        $sheet = self::findSheet($book, 'Preguntas frecuentes');
        $rows = $sheet ? self::tableRows($sheet, 'Pregunta del cliente') : null;
        if ($rows !== null) {
            $found = true;
            $n = $empty = 0;
            foreach ($rows as $c) {
                $q = self::cell($c, 1);
                $prof = self::norm(self::cell($c, 3));
                $idProfile = ($prof !== '' && $prof !== 'todos' && isset($profiles[$prof])) ? $profiles[$prof] : 0;
                self::upsert('josramostrador_faq', 'id_faq', 'question', $q, ['question' => pSQL($q), 'answer' => pSQL(self::cell($c, 2)), 'id_profile' => (int) $idProfile]);
                ++$n;
                if (self::cell($c, 2) === '') {
                    ++$empty;
                }
            }
            $ok[] = 'Preguntas frecuentes: ' . $n . ' guardadas.';
            if ($empty) {
                $warn[] = $empty . ' preguntas no tienen respuesta. El asistente no las enseña hasta que la tengan.';
            }
        }

        if (!$found) {
            throw new Exception('El Excel no tiene ninguna de las hojas del cuestionario (Tienda, Cortes, Ocasiones, Productos, Packs, Preguntas frecuentes). Descarga el cuestionario desde esta pestaña y rellena ese.');
        }

        return ['ok' => $ok, 'warn' => $warn];
    }
}
