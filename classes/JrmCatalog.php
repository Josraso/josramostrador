<?php
/**
 * josramostrador - catálogo: combinaciones por tamaño, packs, envasado al vacío y portes.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JrmCatalog
{
    /** Evita que el ajuste del vacío se llame a sí mismo al guardar el carrito */
    public static $busy = false;

    /* ---------------- Atributos ---------------- */

    public static function attributeClass()
    {
        return class_exists('ProductAttribute') ? 'ProductAttribute' : 'Attribute';
    }

    protected static function langValue($text)
    {
        $out = [];
        foreach (Language::getLanguages(false) as $l) {
            $out[(int) $l['id_lang']] = $text;
        }

        return $out;
    }

    /** Grupo de atributos "Tamaño de pieza" (lo crea si no existe) */
    public static function getAttributeGroupId()
    {
        $id = (int) Configuration::get('JRM_ID_ATTR_GROUP');
        if ($id) {
            $g = new AttributeGroup($id);
            if (Validate::isLoadedObject($g)) {
                return $id;
            }
        }
        $g = new AttributeGroup();
        $g->is_color_group = 0;
        $g->group_type = 'radio';
        $g->name = self::langValue('Tamaño de pieza');
        $g->public_name = self::langValue('Tamaño');
        if (!$g->add()) {
            throw new Exception('No se ha podido crear el grupo de atributos "Tamaño de pieza". Revisa que la tabla attribute_group no tenga problemas.');
        }
        Configuration::updateValue('JRM_ID_ATTR_GROUP', (int) $g->id);

        return (int) $g->id;
    }

    public static function attributeName($profile, $g)
    {
        $label = JrmData::sizeLabel($profile, $g);
        $w = '~' . JrmData::formatWeight($g);

        return $label !== '' ? $label . ' (' . $w . ')' : $w;
    }

    public static function getAttributeId($idGroup, $name)
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $id = (int) Db::getInstance()->getValue('SELECT a.`id_attribute` FROM `' . _DB_PREFIX_ . 'attribute` a
            INNER JOIN `' . _DB_PREFIX_ . 'attribute_lang` al ON (al.`id_attribute` = a.`id_attribute` AND al.`id_lang` = ' . $idLang . ')
            WHERE a.`id_attribute_group` = ' . (int) $idGroup . ' AND al.`name` = \'' . pSQL($name) . '\'');
        if ($id) {
            return $id;
        }
        $class = self::attributeClass();
        $a = new $class();
        $a->id_attribute_group = (int) $idGroup;
        $a->name = self::langValue($name);
        $a->color = '';
        if (!$a->add()) {
            throw new Exception('No se ha podido crear el atributo "' . $name . '".');
        }

        return (int) $a->id;
    }

    /* ---------------- Precios ---------------- */

    public static function piecePriceTtc($priceKg, $g, $marginG)
    {
        return round((float) $priceKg * ((int) $g + (int) $marginG) / 1000, 2);
    }

    public static function pieceWeightKg($g, $marginG)
    {
        return round(((int) $g + (int) $marginG) / 1000, 3);
    }

    protected static function taxRate($idProduct)
    {
        return (float) Tax::getProductTaxRate((int) $idProduct);
    }

    /* ---------------- Combinaciones ---------------- */

    /**
     * Crea o actualiza las combinaciones del producto según su configuración.
     * Devuelve una lista de textos con lo hecho. Lanza Exception con el motivo si no se puede.
     */
    public static function syncProduct($idProduct)
    {
        $cfg = JrmData::getProductConfig($idProduct);
        if (!$cfg) {
            throw new Exception('El producto ' . (int) $idProduct . ' no está configurado en el módulo.');
        }
        $profile = JrmData::getProfile($cfg['id_profile']);
        if (!$profile) {
            throw new Exception('El producto ' . (int) $idProduct . ' no tiene un corte válido. Elige uno en Productos.');
        }
        $product = new Product((int) $idProduct);
        if (!Validate::isLoadedObject($product)) {
            throw new Exception('El producto con ID ' . (int) $idProduct . ' no existe en la tienda.');
        }
        if (Pack::isPack((int) $idProduct)) {
            throw new Exception('El producto ' . (int) $idProduct . ' es un pack y no puede venderse por piezas. Usa un producto normal.');
        }
        $sizes = JrmData::intList($cfg['sizes']);
        sort($sizes);
        if (!$sizes) {
            throw new Exception('El producto ' . (int) $idProduct . ' no tiene tamaños. Escribe los gramos separados por comas.');
        }
        if ((float) $cfg['price_kg'] <= 0) {
            throw new Exception('El producto ' . (int) $idProduct . ' no tiene precio por kilo.');
        }

        $idGroup = self::getAttributeGroupId();
        $db = Db::getInstance();

        // Combinaciones con atributos que no son del módulo: no se tocan
        $foreign = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_attribute` pa
            INNER JOIN `' . _DB_PREFIX_ . 'product_attribute_combination` pac ON (pac.`id_product_attribute` = pa.`id_product_attribute`)
            INNER JOIN `' . _DB_PREFIX_ . 'attribute` a ON (a.`id_attribute` = pac.`id_attribute`)
            WHERE pa.`id_product` = ' . (int) $idProduct . ' AND a.`id_attribute_group` <> ' . (int) $idGroup);
        if ($foreign) {
            throw new Exception('"' . Product::getProductName((int) $idProduct) . '" ya tiene combinaciones con otros atributos (por ejemplo, por kilos). '
                . 'Para no romperlas no se tocan: duplica el producto sin combinaciones o crea uno nuevo y configúralo aquí.');
        }

        $margin = (int) $profile['margin_g'];
        $rate = self::taxRate($idProduct);
        $prices = [];
        foreach ($sizes as $g) {
            $prices[$g] = self::piecePriceTtc($cfg['price_kg'], $g, $margin) / (1 + $rate / 100);
        }
        $base = min($prices);
        $done = [];

        $map = JrmData::getSizes($idProduct);
        foreach ($sizes as $g) {
            $idAttr = self::getAttributeId($idGroup, self::attributeName($profile, $g));
            $ipa = 0;
            if (isset($map[$g])) {
                $c = new Combination((int) $map[$g]['id_product_attribute']);
                if (Validate::isLoadedObject($c) && (int) $c->id_product === (int) $idProduct) {
                    $ipa = (int) $c->id;
                }
            }
            if (!$ipa) {
                // ¿ya hay una combinación con ese atributo?
                $ipa = (int) $db->getValue('SELECT pa.`id_product_attribute` FROM `' . _DB_PREFIX_ . 'product_attribute` pa
                    INNER JOIN `' . _DB_PREFIX_ . 'product_attribute_combination` pac ON (pac.`id_product_attribute` = pa.`id_product_attribute`)
                    WHERE pa.`id_product` = ' . (int) $idProduct . ' AND pac.`id_attribute` = ' . (int) $idAttr);
            }
            $isNew = !$ipa;
            $c = $ipa ? new Combination($ipa) : new Combination();
            $c->id_product = (int) $idProduct;
            $c->price = round($prices[$g] - $base, 6);
            $c->weight = self::pieceWeightKg($g, $margin);
            $c->minimal_quantity = 1;
            if ($isNew) {
                $c->default_on = null;
                if (!$c->add()) {
                    throw new Exception('No se ha podido crear la combinación de ' . JrmData::formatWeight($g) . ' en el producto ' . (int) $idProduct . '.');
                }
                $initial = (int) Configuration::get('JRM_INITIAL_STOCK');
                if ($initial > 0) {
                    StockAvailable::setQuantity((int) $idProduct, (int) $c->id, $initial);
                }
            } elseif (!$c->update()) {
                throw new Exception('No se ha podido actualizar la combinación de ' . JrmData::formatWeight($g) . ' en el producto ' . (int) $idProduct . '.');
            }
            $c->setAttributes([(int) $idAttr]);
            $db->execute('REPLACE INTO `' . _DB_PREFIX_ . 'josramostrador_size` (`id_product`, `size_g`, `id_product_attribute`, `id_attribute`)
                VALUES (' . (int) $idProduct . ', ' . (int) $g . ', ' . (int) $c->id . ', ' . (int) $idAttr . ')');
            $done[$g] = (int) $c->id;
        }

        // Tamaños que ya no se venden
        $removed = 0;
        foreach ($map as $g => $row) {
            if (!isset($done[$g])) {
                $c = new Combination((int) $row['id_product_attribute']);
                if (Validate::isLoadedObject($c) && (int) $c->id_product === (int) $idProduct) {
                    $c->delete();
                    ++$removed;
                }
                $db->delete('josramostrador_size', '`id_product` = ' . (int) $idProduct . ' AND `size_g` = ' . (int) $g);
            }
        }

        // Producto: precio base = pieza más barata, peso en las combinaciones
        $product = new Product((int) $idProduct);
        $product->price = round($base, 6);
        $product->weight = 0;
        if (property_exists($product, 'product_type')) {
            $product->product_type = 'combinations';
        }
        if (!$product->update()) {
            throw new Exception('No se ha podido guardar el precio base del producto ' . (int) $idProduct . '.');
        }
        $middle = $sizes[(int) floor((count($sizes) - 1) / 2)];
        $product->deleteDefaultAttributes();
        $product->setDefaultAttribute((int) $done[$middle]);
        Product::updateDefaultAttribute((int) $idProduct);

        $lines = [];
        foreach ($sizes as $g) {
            $lines[] = self::attributeName($profile, $g) . ': ' . number_format(self::piecePriceTtc($cfg['price_kg'], $g, $margin), 2, ',', '.') . ' €' . ', ' . JrmData::formatWeight($g + $margin) . ' para el envío';
        }
        if ($removed) {
            $lines[] = 'Quitadas ' . $removed . ' combinaciones de tamaños que ya no vendes.';
        }

        return $lines;
    }

    /* ---------------- Productos nuevos ---------------- */

    /** Crea un producto desactivado, de cero, para venderlo por piezas */
    public static function createBlankProduct($name, $priceKg = 0, $reference = '')
    {
        $p = new Product();
        $p->name = self::langValue($name);
        $p->link_rewrite = self::langValue(Tools::str2url($name) ?: 'producto');
        $p->id_category_default = (int) Configuration::get('PS_HOME_CATEGORY');
        $p->id_tax_rules_group = (int) Configuration::get('JRM_DEFAULT_TAX');
        $p->price = 0;
        $p->active = 0;
        $p->visibility = 'both';
        $p->reference = Tools::substr((string) $reference, 0, 64);
        if (!$p->add()) {
            throw new Exception('No se ha podido crear el producto "' . $name . '".');
        }
        $p->addToCategories([(int) Configuration::get('PS_HOME_CATEGORY')]);

        return (int) $p->id;
    }

    /* ---------------- Packs ---------------- */

    /** Crea o actualiza el pack nativo de PrestaShop. Devuelve su ID. */
    public static function syncPack($idPack)
    {
        $row = JrmData::getRow('pack', $idPack);
        if (!$row) {
            throw new Exception('El pack ' . (int) $idPack . ' no existe.');
        }
        $cfg = JrmData::getProductConfig($row['id_product']);
        if (!$cfg) {
            throw new Exception('El pack "' . $row['name'] . '" es de un producto que no está configurado por piezas.');
        }
        $profile = JrmData::getProfile($cfg['id_profile']);
        $sizes = JrmData::getSizes($row['id_product']);
        if (!isset($sizes[(int) $row['size_g']])) {
            throw new Exception('El pack "' . $row['name'] . '" usa piezas de ' . JrmData::formatWeight($row['size_g'])
                . ', pero el producto no tiene ese tamaño generado. Añádelo a sus tamaños y guarda el producto.');
        }
        if ((int) $row['pieces'] < 1 || (float) $row['price'] <= 0) {
            throw new Exception('El pack "' . $row['name'] . '" necesita número de piezas y precio.');
        }
        $ipa = (int) $sizes[(int) $row['size_g']]['id_product_attribute'];
        $base = new Product((int) $row['id_product']);

        $pack = null;
        if ((int) $row['id_product_pack']) {
            $pack = new Product((int) $row['id_product_pack']);
            if (!Validate::isLoadedObject($pack)) {
                $pack = null;
            }
        }
        $isNew = !$pack;
        if ($isNew) {
            $pack = new Product();
            $pack->name = self::langValue($row['name']);
            $pack->link_rewrite = self::langValue(Tools::str2url($row['name']) ?: 'pack');
            $pack->id_category_default = (int) $base->id_category_default;
            $pack->active = 0;
            $pack->visibility = 'both';
        }
        $pack->id_tax_rules_group = (int) $base->id_tax_rules_group;
        $rate = self::taxRate((int) $base->id);
        $pack->price = round((float) $row['price'] / (1 + $rate / 100), 6);
        $pack->weight = round((int) $row['pieces'] * self::pieceWeightKg($row['size_g'], $profile ? $profile['margin_g'] : 0), 3);
        $pack->pack_stock_type = 1;
        if (property_exists($pack, 'product_type')) {
            $pack->product_type = 'pack';
        }
        if (!($isNew ? $pack->add() : $pack->update())) {
            throw new Exception('No se ha podido guardar el pack "' . $row['name'] . '" en la tienda.');
        }
        if ($isNew) {
            $pack->addToCategories($base->getCategories());
            StockAvailable::setProductOutOfStock((int) $pack->id, (int) StockAvailable::outOfStock((int) $base->id));
        }
        Pack::deleteItems((int) $pack->id);
        if (!Pack::addItem((int) $pack->id, (int) $base->id, (int) $row['pieces'], $ipa)) {
            throw new Exception('No se han podido meter las piezas en el pack "' . $row['name'] . '".');
        }
        Db::getInstance()->update('josramostrador_pack', ['id_product_pack' => (int) $pack->id], '`id_jrm_pack` = ' . (int) $idPack);

        return (int) $pack->id;
    }

    /* ---------------- Envasado al vacío ---------------- */

    public static function vacuumProductId($create = false)
    {
        $id = (int) Configuration::get('JRM_ID_VACUUM_PRODUCT');
        if ($id && Validate::isLoadedObject(new Product($id))) {
            return $id;
        }
        if (!$create) {
            return 0;
        }
        $p = new Product();
        $p->name = self::langValue('Envasado al vacío individual');
        $p->link_rewrite = self::langValue('envasado-al-vacio-individual');
        $p->id_category_default = (int) Configuration::get('PS_HOME_CATEGORY');
        $p->id_tax_rules_group = (int) Configuration::get('JRM_DEFAULT_TAX');
        $p->price = 0;
        $p->active = 1;
        $p->visibility = 'none';
        $p->available_for_order = 1;
        $p->show_price = 1;
        $p->weight = 0;
        $p->reference = 'JRM-VACIO';
        if (!$p->add()) {
            throw new Exception('No se ha podido crear el producto de servicio "Envasado al vacío individual".');
        }
        $p->addToCategories([(int) Configuration::get('PS_HOME_CATEGORY')]);
        StockAvailable::setProductOutOfStock((int) $p->id, 1);
        StockAvailable::setQuantity((int) $p->id, 0, 99999);
        Configuration::updateValue('JRM_ID_VACUUM_PRODUCT', (int) $p->id);
        self::updateVacuumPrice();

        return (int) $p->id;
    }

    public static function updateVacuumPrice()
    {
        $id = self::vacuumProductId(false);
        if (!$id) {
            return false;
        }
        $p = new Product($id);
        $p->id_tax_rules_group = (int) Configuration::get('JRM_DEFAULT_TAX');
        $p->update();
        $rate = self::taxRate($id);
        $p = new Product($id);
        $p->price = round((float) Configuration::get('JRM_VACUUM_PRICE') / (1 + $rate / 100), 6);

        return $p->update();
    }

    protected static function cartQty($idCart, $idProduct, $ipa)
    {
        return (int) Db::getInstance()->getValue('SELECT SUM(`quantity`) FROM `' . _DB_PREFIX_ . 'cart_product`
            WHERE `id_cart` = ' . (int) $idCart . ' AND `id_product` = ' . (int) $idProduct . ' AND `id_product_attribute` = ' . (int) $ipa);
    }

    /** Apunta piezas al vacío para una línea del carrito y ajusta la línea del envasado */
    public static function addVacuum(Cart $cart, $idProduct, $ipa, $qty)
    {
        $cfg = JrmData::getProductConfig($idProduct, true);
        if (!$cfg || !(int) $cfg['vacuum']) {
            throw new Exception('Este producto no se envasa al vacío.');
        }
        $db = Db::getInstance();
        $db->execute('INSERT INTO `' . _DB_PREFIX_ . 'josramostrador_cart_vac` (`id_cart`, `id_product`, `id_product_attribute`, `qty`)
            VALUES (' . (int) $cart->id . ', ' . (int) $idProduct . ', ' . (int) $ipa . ', ' . max(0, (int) $qty) . ')
            ON DUPLICATE KEY UPDATE `qty` = `qty` + ' . max(0, (int) $qty));

        return self::syncVacuum($cart, true);
    }

    /**
     * Deja la línea "Envasado al vacío" igual a las piezas apuntadas (nunca más que las piezas de carne).
     * Si el cliente baja el envasado en el carrito, se respeta.
     */
    public static function syncVacuum(Cart $cart, $fromApi = false)
    {
        if (self::$busy || !Validate::isLoadedObject($cart)) {
            return true;
        }
        $vacId = self::vacuumProductId(false);
        if (!$vacId) {
            return true;
        }
        $db = Db::getInstance();
        $rows = (array) $db->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'josramostrador_cart_vac` WHERE `id_cart` = ' . (int) $cart->id . ' ORDER BY `id_product`, `id_product_attribute`');
        $actual = self::cartQty($cart->id, $vacId, 0);
        if (!$rows && !$actual) {
            return true;
        }
        self::$busy = true;
        try {
            $expected = 0;
            foreach ($rows as $i => $r) {
                $cap = min((int) $r['qty'], self::cartQty($cart->id, $r['id_product'], $r['id_product_attribute']));
                $rows[$i]['qty'] = $cap;
                $expected += $cap;
            }
            if (!$fromApi && $actual < $expected) {
                // El cliente ha bajado el envasado en el carrito: se quitan piezas desde la última línea
                $over = $expected - $actual;
                for ($i = count($rows) - 1; $i >= 0 && $over > 0; --$i) {
                    $take = min($over, $rows[$i]['qty']);
                    $rows[$i]['qty'] -= $take;
                    $over -= $take;
                }
                $expected = $actual;
            }
            foreach ($rows as $r) {
                $where = '`id_cart` = ' . (int) $cart->id . ' AND `id_product` = ' . (int) $r['id_product'] . ' AND `id_product_attribute` = ' . (int) $r['id_product_attribute'];
                if ($r['qty'] > 0) {
                    $db->update('josramostrador_cart_vac', ['qty' => (int) $r['qty']], $where);
                } else {
                    $db->delete('josramostrador_cart_vac', $where);
                }
            }
            if ($actual !== $expected) {
                if ($expected <= 0) {
                    $cart->deleteProduct($vacId, 0);
                } else {
                    $diff = $expected - $actual;
                    $cart->updateQty(abs($diff), $vacId, 0, false, $diff > 0 ? 'up' : 'down', 0, null, false, true);
                }
            }
        } finally {
            self::$busy = false;
        }

        return true;
    }

    /* ---------------- Portes ---------------- */

    /**
     * Calcula los portes con PrestaShop: carrito temporal con lo que ya lleva el cliente más lo que mira,
     * y una dirección temporal en la provincia elegida. Así entran los módulos de portes (cajas, portes gratis...).
     */
    public static function shippingEstimate($idCountry, $idState, array $add)
    {
        $context = Context::getContext();
        $country = new Country((int) $idCountry);
        if (!Validate::isLoadedObject($country) || !$country->active) {
            throw new Exception('El país para calcular los portes no está activo en la tienda.');
        }
        $idZone = (int) $country->id_zone;
        if ((int) $idState) {
            $state = new State((int) $idState);
            if (!Validate::isLoadedObject($state) || (int) $state->id_country !== (int) $country->id) {
                throw new Exception('Esa provincia no es del país configurado.');
            }
            $idZone = (int) State::getIdZone((int) $idState) ?: $idZone;
        }

        $address = null;
        $cart = null;
        $oldCart = $context->cart;
        self::$busy = true;
        try {
            $address = new Address();
            $address->id_country = (int) $country->id;
            $address->id_state = (int) $idState;
            $address->id_customer = (isset($context->customer) && $context->customer->id) ? (int) $context->customer->id : 0;
            $address->alias = 'Calculo de portes';
            $address->lastname = 'Portes';
            $address->firstname = 'Calculo';
            $address->address1 = 'Calculo de portes';
            $address->city = 'Calculo';
            $address->postcode = '';
            if (!$address->add()) {
                throw new Exception('No se ha podido preparar el cálculo de portes.');
            }

            $cart = new Cart();
            $cart->id_lang = (int) $context->language->id;
            $cart->id_currency = (int) $context->currency->id;
            $cart->id_shop = (int) $context->shop->id;
            $cart->id_shop_group = (int) $context->shop->id_shop_group;
            $cart->id_customer = (int) $address->id_customer;
            $cart->id_guest = isset($context->cookie->id_guest) ? (int) $context->cookie->id_guest : 0;
            $cart->id_address_delivery = (int) $address->id;
            $cart->id_address_invoice = (int) $address->id;
            if (!$cart->add()) {
                throw new Exception('No se ha podido preparar el cálculo de portes.');
            }

            $lines = [];
            if ($oldCart && Validate::isLoadedObject($oldCart)) {
                foreach ((array) $oldCart->getProducts() as $p) {
                    $lines[] = [(int) $p['id_product'], (int) $p['id_product_attribute'], (int) $p['cart_quantity']];
                }
            }
            foreach ($add as $l) {
                if ((int) $l[2] > 0) {
                    $lines[] = [(int) $l[0], (int) $l[1], (int) $l[2]];
                }
            }
            if (!$lines) {
                throw new Exception('No hay nada que enviar.');
            }
            foreach ($lines as $l) {
                $cart->updateQty($l[2], $l[0], $l[1] ?: null, false, 'up', (int) $address->id, null, false, true);
            }
            $context->cart = $cart;

            $groups = method_exists('FrontController', 'getCurrentCustomerGroups') ? FrontController::getCurrentCustomerGroups() : [];
            $carriers = Carrier::getCarriersForOrder($idZone, $groups ?: null, $cart);
            $out = [];
            foreach ((array) $carriers as $c) {
                if (!isset($c['price'])) {
                    continue;
                }
                $out[] = [
                    'name' => (string) $c['name'],
                    'delay' => isset($c['delay']) ? (string) $c['delay'] : '',
                    'price' => round((float) $c['price'], 2),
                ];
            }
            usort($out, function ($a, $b) {
                return $a['price'] == $b['price'] ? 0 : ($a['price'] < $b['price'] ? -1 : 1);
            });
            $total = (float) $cart->getOrderTotal(true, Cart::ONLY_PRODUCTS);
            $weight = (float) $cart->getTotalWeight();
            $free = (float) Configuration::get('PS_SHIPPING_FREE_PRICE');
            if ($free > 0) {
                $free = (float) Tools::convertPrice($free, $context->currency);
            }

            return [
                'carriers' => array_slice($out, 0, 3),
                'total' => round($total, 2),
                'weight' => round($weight, 3),
                'free_from' => $free > 0 ? round($free, 2) : 0,
                'remaining' => $free > 0 ? round(max(0, $free - $total), 2) : 0,
                'with_cart' => $oldCart && Validate::isLoadedObject($oldCart) && $oldCart->nbProducts() > 0,
            ];
        } finally {
            $context->cart = $oldCart;
            if ($cart && $cart->id) {
                $cart->delete();
            }
            if ($address && $address->id) {
                Db::getInstance()->delete('address', '`id_address` = ' . (int) $address->id);
            }
            self::$busy = false;
        }
    }
}
