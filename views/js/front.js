/**
 * josramostrador - ficha por piezas: tamaño, número de piezas, envasado, packs, portes,
 * calculadora por comensales y asistente guiado.
 *
 * @author josra
 */
(function () {
  'use strict';

  var D = window.jrmData;
  if (!D) { return; }

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function form(data) {
    var fd = new FormData();
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fd;
  }
  function api(action, data) {
    data = data || {};
    data.action = action; data.token = D.token; data.ajax = 1;
    return fetch(D.api, { method: 'POST', body: form(data), credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }
  function stat(event, label) {
    try {
      var fd = form({ action: 'stat', token: D.token, ajax: 1, id_product: D.idProduct, event: event, label: label || '' });
      if (navigator.sendBeacon) { navigator.sendBeacon(D.api, fd); } else { fetch(D.api, { method: 'POST', body: fd, credentials: 'same-origin' }); }
    } catch (e) { /* las estadísticas nunca deben romper la ficha */ }
  }

  // Ficha por kilos: solo contamos el paso a la ficha por piezas
  if (D.kiloOnly) {
    document.addEventListener('click', function (e) {
      if (e.target.closest && e.target.closest('[data-jrm-kilo]')) { stat('kilo_link', ''); }
    });
    return;
  }

  var fmt;
  try { fmt = new Intl.NumberFormat(D.locale || 'es-ES', { style: 'currency', currency: D.currency || 'EUR' }); } catch (e) { fmt = null; }
  function shipNote() {
    var S = D.ship || {};
    return 'Más el transporte' + (S.free > 0 ? ', gratis desde ' + eur(S.free) : '') + '.' + (S.notice ? ' ' + S.notice : '');
  }
  function eur(n) { return fmt ? fmt.format(n) : (Math.round(n * 100) / 100).toFixed(2).replace('.', ',') + ' €'; }
  function kg(g) {
    g = Math.round(g);
    if (g >= 1000) { return String(Math.round(g / 10) / 100).replace('.', ',') + ' kg'; }
    return g + ' g';
  }
  function cap(s) { s = String(s || ''); return s.charAt(0).toUpperCase() + s.slice(1); }

  var P = D.profile;
  var fem = !!P.feminine;
  var sizes = D.sizes;
  var quick = (D.quick && D.quick.length) ? D.quick : [1, 2, 4, 6];
  var state = {
    size: D.defaultSize,
    qty: quick.indexOf(2) !== -1 ? 2 : quick[0],
    pack: 'granel',
    idState: D.shipping ? (D.shipping.state || 0) : 0,
    occ: 0,
    adding: false
  };

  function sizeBy(g) { for (var i = 0; i < sizes.length; i++) { if (sizes[i].g === g) { return sizes[i]; } } return sizes[0]; }
  /** Para cuántos da una pieza: lo que dijo el carnicero, o por los gramos por adulto */
  function persons(g) { return (P.persons && P.persons[g]) ? +P.persons[g] : g * (P.yield / 100) / Math.max(1, P.gPerson); }
  function personsText(x) {
    if (x < 0.75) { return 'medio plato'; }
    var r = Math.round(x);
    if (Math.abs(x - r) < 0.25) { return r === 1 ? '1 persona' : r + ' personas'; }
    return Math.floor(x) + '-' + Math.ceil(x) + ' personas';
  }
  function pieceName(n) { return n === 1 ? P.singular : P.plural; }
  function useVac() { return !!D.vacuum && state.pack === 'vacio'; }
  function sizeTitle(s) { return s.label ? s.label + ' · ~' + kg(s.g) : '~' + kg(s.g); }

  /* ---------------- Montaje ---------------- */

  var root = document.createElement('section');
  root.className = 'jrm';
  root.setAttribute('aria-label', 'Compra por piezas');
  var tol = Math.max(0, D.tolerance || 0);
  root.innerHTML =
    // Ayuda arriba: asistente y calculadora (sin botones flotantes que se crucen con otros)
    ((D.showAssistant || D.showCalc) ? '<div class="jrm-help">' +
      (D.showAssistant ? '<button type="button" class="jrm-help__btn jrm-help__btn--main" data-r="open-chat" aria-expanded="false"><span class="jrm-help__dot" aria-hidden="true"></span>' + esc(D.texts.ask || D.texts.assistant) + '</button>' : '') +
      (D.showCalc ? '<button type="button" class="jrm-help__btn" data-r="open-calc" aria-expanded="false">¿Cuánto pido? Calcúlalo</button>' : '') +
    '</div><div data-r="chat-slot"></div>' : '') +
    (D.showCalc ? '<div class="jrm-calc" data-r="calc" hidden><b class="jrm-calc__title">¿Cuánto necesitas?</b>' +
      '<div class="jrm-calc__grid"><label>Adultos<input type="number" min="0" max="99" value="4" inputmode="numeric" data-r="adults"></label>' +
      '<label>Niños<input type="number" min="0" max="99" value="0" inputmode="numeric" data-r="kids"></label></div>' +
      '<div class="jrm-calc__occ"><span>¿Qué plan tenéis?</span><div class="jrm-chips" data-r="occ"></div></div>' +
      '<div class="jrm-recs" data-r="recs"></div><p class="jrm-note" data-r="calc-note"></p></div>' : '') +
    '<div class="jrm-step"><div class="jrm-label"><b>1. Elige el tamaño</b><span class="jrm-hint">' + esc(eur(D.priceKg)) + '/kg</span></div><div class="jrm-grid" data-r="sizes"></div>' +
      '<p class="jrm-approx"><b>~</b> peso aproximado: se corta a mano' + (tol ? ' (±' + tol + ' %)' : '') + '. Pagas el precio de la tarjeta, ni más ni menos; el transporte va aparte.</p></div>' +
    '<div class="jrm-step"><div class="jrm-label"><b>2. ¿' + (fem ? 'Cuántas' : 'Cuántos') + ' ' + esc(P.plural) + '?</b></div>' +
      '<div class="jrm-qty"><div class="jrm-stepper"><button type="button" data-r="minus" aria-label="Una menos">−</button><output data-r="qty" aria-live="polite"></output><button type="button" data-r="plus" aria-label="Una más">+</button></div>' +
      '<div class="jrm-quick" data-r="quick"></div></div></div>' +
    (D.vacuum ? '<div class="jrm-step"><div class="jrm-label"><b>3. ¿Cómo te lo envasamos?</b></div><div class="jrm-grid jrm-grid--2" data-r="pack"></div></div>' : '') +
    (D.packs.length ? '<div class="jrm-step jrm-packs"><div class="jrm-label"><b>' + esc(D.packsTitle || 'Packs') + '</b></div><div class="jrm-packlist" data-r="packs"></div></div>' : '') +
    '<div class="jrm-summary" data-r="summary" aria-live="polite"></div>' +
    (D.shipping ? '<div class="jrm-ship" data-r="ship"></div>' : '') +
    '<div class="jrm-actions"><button type="button" class="jrm-btn" data-r="add">Añadir al carrito</button></div>' +
    '<div class="jrm-msg" data-r="msg" role="status"></div>' +
    (D.faq.length ? '<div class="jrm-faq"><b>Preguntas frecuentes</b>' + D.faq.map(function (f) {
      return '<details><summary>' + esc(f.q) + '</summary><p>' + esc(f.a) + '</p></details>';
    }).join('') + '</div>' : '');

  function R(name) { return root.querySelector('[data-r="' + name + '"]'); }

  function place() {
    if (document.body.contains(root)) { return; }
    var custom = $('[data-jrm-mount="custom"]');
    var formEl = $('#add-to-cart-or-refresh');
    var mount = $('[data-jrm-mount]');
    // Debajo del precio, en el sitio de las variantes (dentro del formulario, pero sin campos con nombre)
    var variants = formEl ? formEl.querySelector('.product-variants') : null;
    if (custom) { custom.appendChild(root); } else if (variants && variants.parentNode) { variants.parentNode.insertBefore(root, variants); } else if (formEl && formEl.parentNode) { formEl.parentNode.insertBefore(root, formEl); } else if (mount) { mount.appendChild(root); } else { return; }
    document.documentElement.classList.add('jrm-on');
    if (D.hideNative) { document.documentElement.classList.add('jrm-hide-native'); }
  }

  /* ---------------- PrestaShop: combinación y cantidad de la plantilla ---------------- */

  function nativeInputs() { return $$('[name="group[' + D.group + ']"]'); }

  function hideNativeGroup() {
    nativeInputs().forEach(function (i) {
      var box = i.closest('.product-variants-item') || i.closest('.jf-variant') || i.closest('.form-group');
      if (box) { box.classList.add('jrm-hidden'); }
    });
    // Si en el bloque de variantes solo estaba el tamaño, se oculta el bloque entero
    $$('.product-variants').forEach(function (v) {
      var visible = Array.prototype.some.call(v.children, function (c) { return !c.classList.contains('jrm-hidden') && c.offsetParent !== null; });
      v.classList.toggle('jrm-hidden', !visible && !!v.querySelector('.jrm-hidden'));
    });
  }

  function syncNative(fire) {
    var s = sizeBy(state.size);
    var changed = false;
    nativeInputs().forEach(function (i) {
      if (i.type === 'radio') {
        if (+i.value === s.attr && !i.checked) { i.checked = true; changed = i; }
      } else if (i.tagName === 'SELECT' && +i.value !== s.attr) {
        i.value = String(s.attr); changed = i;
      }
    });
    var q = $('#quantity_wanted');
    if (q) { q.value = state.qty; }
    if (changed && fire) { changed.dispatchEvent(new Event('change', { bubbles: true })); }
  }

  /* ---------------- Pintar ---------------- */

  function renderSizes() {
    R('sizes').innerHTML = sizes.map(function (s) {
      return '<button type="button" class="jrm-card" data-g="' + s.g + '" aria-pressed="' + (s.g === state.size) + '"' + (s.available ? '' : ' disabled') + '>' +
        (s.g === D.defaultSize && sizes.length > 2 ? '<span class="jrm-pop">El más pedido</span>' : '') +
        (s.label ? '<span class="jrm-card__tag">' + esc(s.label) + '</span>' : '') +
        '<span class="jrm-card__big">~' + esc(kg(s.g)) + '</span>' +
        '<span class="jrm-card__sub">para ' + esc(personsText(persons(s.g))) + '</span>' +
        '<span class="jrm-card__price">' + (s.available ? esc(eur(s.price)) + ' / ' + esc(P.singular) : 'Agotado') + '</span></button>';
    }).join('');
  }

  function renderQty() {
    R('qty').textContent = state.qty;
    R('quick').innerHTML = quick.map(function (n) {
      return '<button type="button" data-n="' + n + '" aria-pressed="' + (n === state.qty) + '">' + n + '</button>';
    }).join('');
  }

  function renderPack() {
    if (!D.vacuum) { return; }
    var opts = [
      { id: 'granel', t: 'Todo junto', d: 'En la misma bandeja', p: 'Incluido' },
      { id: 'vacio', t: 'Al vacío, ' + (fem ? 'una a una' : 'uno a uno'), d: 'Cada pieza en su bolsa. Ideal para congelar', p: '+' + eur(D.vacuum.price) + ' por pieza' }
    ];
    R('pack').innerHTML = opts.map(function (o) {
      return '<button type="button" class="jrm-card" data-k="' + o.id + '" aria-pressed="' + (o.id === state.pack) + '"><span class="jrm-card__big jrm-card__big--sm">' + esc(o.t) + '</span>' +
        '<span class="jrm-card__sub">' + esc(o.d) + '</span><span class="jrm-card__price">' + esc(o.p) + '</span></button>';
    }).join('');
  }

  function renderPacks() {
    if (!D.packs.length) { return; }
    R('packs').innerHTML = D.packs.map(function (p, i) {
      var save = p.regular > p.price + 0.009 ? '<span class="jrm-save">Ahorras ' + esc(eur(p.regular - p.price)) + '</span>' : '';
      return '<div class="jrm-pack"><div><b>' + esc(p.name) + '</b><span class="jrm-card__sub">' + esc(p.pieces + ' ' + pieceName(p.pieces) + ' de ~' + kg(p.g)) + '</span>' + save + '</div>' +
        '<div class="jrm-pack__buy"><span class="jrm-pack__price">' + esc(eur(p.price)) + '</span><button type="button" class="jrm-btn jrm-btn--sm" data-pack="' + i + '">Añadir</button></div></div>';
    }).join('');
  }

  function renderSummary() {
    var s = sizeBy(state.size), q = state.qty;
    var lo = Math.round(s.g * (1 - tol / 100)), hi = Math.round(s.g * (1 + tol / 100));
    var ppl = Math.max(1, Math.round(persons(s.g) * q));
    var vac = useVac() ? D.vacuum.price * q : 0;
    var total = s.price * q + vac;
    var weightTxt = tol ? 'Cada pieza pesa entre ' + kg(lo) + ' y ' + kg(hi) + '. ' : '';
    R('summary').innerHTML =
      '<p class="jrm-summary__big">Te llevas ' + q + ' ' + esc(pieceName(q)) + ' de ~' + esc(kg(s.g)) + (q > 1 ? (fem ? ' cada una' : ' cada uno') : '') +
        ' (~' + esc(kg(s.g * q)) + ' en total). Da para unas ' + ppl + ' ' + (ppl === 1 ? 'persona' : 'personas') + '.</p>' +
      '<div class="jrm-row"><span>' + q + ' × ' + esc(eur(s.price)) + '</span><span>a ' + esc(eur(D.priceKg)) + '/kg</span></div>' +
      (vac ? '<div class="jrm-row"><span>Envasado al vacío, ' + q + ' × ' + esc(eur(D.vacuum.price)) + '</span><span>' + esc(eur(vac)) + '</span></div>' : '') +
      '<div class="jrm-total">' + esc(eur(total)) + '</div>' +
      '<p class="jrm-note">' + esc(weightTxt) + 'Precio cerrado de la carne. ' + esc(shipNote()) + '</p>';
    var add = R('add');
    add.disabled = !s.available || state.adding;
  }

  /* ---------------- Portes ---------------- */

  var shipTimer = null, shipSeq = 0;
  function renderShipBox() {
    var box = R('ship'); if (!box) { return; }
    var S = D.shipping;
    var ctrl = S.states.length
      ? '<select data-r="prov" aria-label="Provincia"><option value="0">Elige tu provincia</option>' + S.states.map(function (st) {
        return '<option value="' + st.id + '"' + (st.id === state.idState ? ' selected' : '') + '>' + esc(st.name) + '</option>';
      }).join('') + '</select>'
      : '<button type="button" class="jrm-link" data-r="ship-go">Calcular los portes a ' + esc(S.countryName) + '</button>';
    box.innerHTML = '<label class="jrm-ship__title">Calcula los portes</label>' + ctrl + '<div class="jrm-ship__res" data-r="ship-res" aria-live="polite"></div>';
    if (state.idState || !S.states.length) { scheduleShip(0, !S.states.length ? false : true); }
  }
  function stateName() {
    var S = D.shipping;
    for (var i = 0; i < S.states.length; i++) { if (S.states[i].id === state.idState) { return S.states[i].name; } }
    return S.countryName;
  }
  function scheduleShip(delay, auto) {
    if (!D.shipping) { return; }
    if (D.shipping.states.length && !state.idState) { return; }
    if (!D.shipping.states.length && auto === false) { return; }
    clearTimeout(shipTimer);
    shipTimer = setTimeout(fetchShip, delay == null ? 500 : delay);
  }
  function fetchShip() {
    var res = R('ship-res'); if (!res) { return; }
    var s = sizeBy(state.size), seq = ++shipSeq;
    res.innerHTML = '<span class="jrm-note">Calculando…</span>';
    api('ship', { id_state: state.idState, id_product: D.idProduct, ipa: s.ipa, qty: state.qty, vac: useVac() ? 1 : 0 }).then(function (r) {
      if (seq !== shipSeq) { return; }
      var notice = D.shipping.notice ? '<span class="jrm-warn">' + esc(D.shipping.notice) + '</span>' : '';
      if (!r.ok) { res.innerHTML = '<span class="jrm-warn">' + esc(r.error || 'No hemos podido calcular los portes.') + '</span>' + notice; return; }
      var c = r.carriers[0], where = stateName();
      var label = r.with_cart ? 'Con lo que ya llevas en el carrito y esto' : 'Con esto';
      var html;
      if (c.price <= 0) {
        html = '<b>' + esc(label) + ', el envío a ' + esc(where) + ' es gratis.</b>';
      } else {
        html = '<b>Envío a ' + esc(where) + ': ' + esc(eur(c.price)) + '</b><span class="jrm-note">' + esc(c.name) + (c.delay ? ', ' + esc(c.delay) : '') +
          '. ' + esc(label) + ' son ' + esc(kg(r.weight * 1000)) + ' para el envío.</span>';
        if (r.remaining > 0) { html += '<span class="jrm-note">Te faltan ' + esc(eur(r.remaining)) + ' para los portes gratis.</span>'; }
      }
      if (r.carriers.length > 1) {
        html += '<span class="jrm-note">También: ' + r.carriers.slice(1).map(function (x) { return esc(x.name) + ' ' + esc(eur(x.price)); }).join(' · ') + '</span>';
      }
      res.innerHTML = html + notice;
    }).catch(function () {
      if (seq === shipSeq) { res.innerHTML = '<span class="jrm-warn">No hemos podido calcular los portes. Inténtalo de nuevo en un momento.</span>'; }
    });
  }

  /* ---------------- Carrito ---------------- */

  function say(text, ok) {
    var m = R('msg');
    m.textContent = text || '';
    m.className = 'jrm-msg' + (text ? (ok ? ' is-ok' : ' is-err') : '');
  }

  function emitCart(resp, idProduct, ipa) {
    if (window.prestashop && typeof window.prestashop.emit === 'function') {
      window.prestashop.emit('updateCart', {
        reason: { idProduct: idProduct, idProductAttribute: ipa, idCustomization: 0, linkAction: 'add-to-cart', cart: resp && resp.cart },
        resp: resp
      });
    }
  }

  function postCart(idProduct, ipa, qty) {
    var data = { token: D.token, id_product: idProduct, id_product_attribute: ipa, qty: qty, add: 1, action: 'update', ajax: 1 };
    var body = Object.keys(data).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(data[k]); }).join('&');
    return fetch(D.cartUrl, {
      method: 'POST', credentials: 'same-origin', body: body,
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', Accept: 'application/json, text/javascript, */*; q=0.01', 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); }).then(function (resp) {
      if (resp && resp.hasError) {
        throw new Error((resp.errors && resp.errors.join ? resp.errors.join(' ') : '') || 'No se ha podido añadir al carrito.');
      }
      return resp;
    });
  }

  /** Añade piezas de un tamaño; si el cliente eligió vacío, apunta también el envasado */
  function addPieces(g, n, from) {
    var s = sizeBy(g);
    if (!s.available) { say('Ese tamaño está agotado ahora mismo. Elige otro.'); return Promise.resolve(false); }
    var vac = useVac();
    state.adding = true; renderSummary(); say('');
    return postCart(D.idProduct, s.ipa, n).then(function (resp) {
      var after = vac ? api('vacuum', { id_product: D.idProduct, ipa: s.ipa, qty: n }).then(function (r) {
        if (!r.ok) { say('Añadido, pero no hemos podido apuntar el envasado al vacío: ' + (r.error || '') + ' Avísanos en el pedido.'); }
      }) : Promise.resolve();
      return after.then(function () {
        emitCart(resp, D.idProduct, s.ipa);
        stat('add', n + ' × ' + kg(g) + (vac ? ' al vacío' : '') + (from ? ' (' + from + ')' : ''));
        if (!R('msg').textContent) { say('Añadido: ' + n + ' ' + pieceName(n) + ' de unos ' + kg(g) + (vac ? ', al vacío' : '') + '.', true); }
        return true;
      });
    }).catch(function (e) {
      say(e.message || 'No se ha podido añadir al carrito. Recarga la página e inténtalo de nuevo.');
      return false;
    }).then(function (ok) {
      setTimeout(function () { state.adding = false; renderSummary(); }, 300);
      return ok;
    });
  }

  function addPack(i) {
    var p = D.packs[i]; if (!p) { return; }
    state.adding = true;
    postCart(p.id, 0, 1).then(function (resp) {
      emitCart(resp, p.id, 0);
      stat('pack', p.name);
      say('Añadido: ' + p.name + '.', true);
    }).catch(function (e) { say(e.message); }).then(function () { setTimeout(function () { state.adding = false; }, 300); });
  }

  // Si el cliente compra con el botón de la plantilla, también se respeta el envasado
  function onNativeAdd(e) {
    if (state.adding || !D.vacuum || state.pack !== 'vacio') { return; }
    var r = e && e.reason;
    if (!r || r.linkAction !== 'add-to-cart' || +r.idProduct !== D.idProduct) { return; }
    var q = +(($('#quantity_wanted') || {}).value) || state.qty;
    api('vacuum', { id_product: D.idProduct, ipa: +r.idProductAttribute || sizeBy(state.size).ipa, qty: q }).then(function () {
      if (window.prestashop) { window.prestashop.emit('updateCart', { reason: { linkAction: 'refresh' }, resp: {} }); }
    });
  }

  /* ---------------- Calculadora ---------------- */

  function need(adults, kids, m) { return (adults + (D.child || 0.6) * kids) * P.gPerson * m; }
  /** Piezas para cubrir los gramos de carne: redondea, pero nunca se queda por debajo del 90 % */
  function piecesFor(g, grams) {
    var gross = grams / (P.yield / 100);
    var n = Math.max(1, Math.round(gross / g));
    if (n * g < gross * 0.9) { n++; }
    return n;
  }

  function renderCalc() {
    var box = R('calc'); if (!box || box.hidden) { return; }
    R('occ').innerHTML = D.occasions.map(function (o, i) {
      return '<button type="button" class="jrm-chip" data-o="' + i + '" aria-pressed="' + (i === state.occ) + '">' + esc(o.name) + '</button>';
    }).join('');
    var a = Math.max(0, +R('adults').value || 0), k = Math.max(0, +R('kids').value || 0);
    var o = D.occasions[state.occ] || D.occasions[0];
    var grams = need(a, k, o.m);
    if (grams <= 0) { R('recs').innerHTML = '<p class="jrm-note">Dime cuántos sois y te digo cuánto pedir.</p>'; R('calc-note').textContent = ''; return; }
    var av = sizes.filter(function (s) { return s.available; });
    var gross = grams / (P.yield / 100);
    var opts = av.map(function (s) {
      var n = piecesFor(s.g, grams);
      return { s: s, n: n, off: Math.abs(n * s.g - gross) };
    });
    if (!opts.length) { R('recs').innerHTML = '<p class="jrm-note">Ahora mismo no hay tamaños disponibles.</p>'; return; }
    // Las 3 que más se ajustan, ordenadas de pieza pequeña a grande
    var top = opts.slice().sort(function (x, y) { return x.off - y.off; }).slice(0, 3);
    var best = top[0];
    top.sort(function (x, y) { return x.s.g - y.s.g; });
    R('recs').innerHTML = '<p class="jrm-note">Necesitáis unos ' + esc(kg(Math.round(gross / 50) * 50)) + (P.bone && P.yield < 100 ? ' contando el hueso' : '') + '. Estas son las opciones:</p>' +
      top.map(function (x) {
        var more = x.n + 1;
        return '<div class="jrm-rec' + (x === best ? ' is-best' : '') + '">' +
          '<div class="jrm-rec__txt">' + (x === best ? '<span class="jrm-rec__tag">Te lo recomiendo</span>' : '') +
          '<b>' + x.n + ' ' + esc(pieceName(x.n)) + ' de ~' + esc(kg(x.s.g)) + '</b>' +
          '<span class="jrm-note">~' + esc(kg(x.n * x.s.g)) + ' en total · ' + x.n + ' × ' + esc(eur(x.s.price)) + ' = <b>' + esc(eur(x.s.price * x.n)) + '</b></span></div>' +
          '<div class="jrm-rec__btns"><button type="button" class="jrm-btn jrm-btn--sm" data-g="' + x.s.g + '" data-n="' + x.n + '">Añadir ' + x.n + '</button>' +
          '<button type="button" class="jrm-btn jrm-btn--sm jrm-btn--ghost" data-g="' + x.s.g + '" data-n="' + more + '" title="Si sois de repetir">' + more + ' para repetir · ' + esc(eur(x.s.price * more)) + '</button></div></div>';
      }).join('');
    var ppl = a + k;
    R('calc-note').textContent = 'Cuento ' + Math.round(P.gPerson * o.m) + ' g por adulto (' + o.name.toLowerCase() + ') y un ' + Math.round((D.child || 0.6) * 100) +
      ' % de eso por niño' + (P.bone && P.yield < 100 ? ', y que el hueso se lleva un ' + (100 - P.yield) + ' %' : '') + '. Es una recomendación para ' + ppl + ' ' + (ppl === 1 ? 'persona' : 'personas') + ', no una regla.';
  }

  /* ---------------- Asistente guiado ---------------- */

  var chatEl = null, fab = null;
  var chat = { people: 0, kids: 0, occ: null, method: null, n: 0, g: 0 };

  /**
   * El chat se abre dentro de la ficha, debajo del botón de arriba, para no cruzarse con los botones
   * flotantes de la tienda (WhatsApp, volver arriba...). El botón flotante es opcional.
   */
  function buildChat() {
    chatEl = document.createElement('div');
    chatEl.className = 'jrm-chat' + (D.fab ? ' jrm-chat--float jrm-chat--' + D.fab : ' jrm-chat--inline'); chatEl.hidden = true;
    chatEl.setAttribute('role', 'region'); chatEl.setAttribute('aria-label', D.texts.assistant || 'Asistente');
    chatEl.innerHTML = '<div class="jrm-chat__head"><b>' + esc(D.texts.assistant) + '</b><button type="button" aria-label="Cerrar" data-c="close">×</button></div>' +
      '<div class="jrm-chat__msgs" data-c="msgs"></div><div class="jrm-chat__opts" data-c="opts"></div>';
    if (D.fab) {
      fab = document.createElement('button');
      fab.type = 'button'; fab.className = 'jrm-fab jrm-fab--' + D.fab; fab.setAttribute('aria-expanded', 'false');
      fab.textContent = D.texts.ask || D.texts.assistant;
      document.body.appendChild(fab); document.body.appendChild(chatEl);
      fab.addEventListener('click', function () { if (chatEl.hidden) { openChat(); } else { closeChat(); } });
    } else {
      (R('chat-slot') || root).appendChild(chatEl);
    }
    chatEl.querySelector('[data-c="close"]').addEventListener('click', closeChat);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !chatEl.hidden) { closeChat(); } });
  }
  function chatToggles() { return [fab, R('open-chat')].filter(Boolean); }
  function C(n) { return chatEl.querySelector('[data-c="' + n + '"]'); }
  function bot(html, me) {
    var d = document.createElement('div');
    d.className = 'jrm-chat__msg' + (me ? ' is-me' : '');
    d.innerHTML = html;
    C('msgs').appendChild(d);
    C('msgs').scrollTop = C('msgs').scrollHeight;
  }
  function options(list) {
    var box = C('opts'); box.innerHTML = '';
    list.forEach(function (o) {
      var b = document.createElement('button');
      b.type = 'button'; b.textContent = o.l;
      if (o.solid) { b.className = 'is-solid'; }
      b.addEventListener('click', function () { if (!o.silent) { bot(esc(o.l), true); } o.go(); });
      box.appendChild(b);
    });
  }
  function openChat() {
    chatEl.hidden = false;
    chatToggles().forEach(function (b) { b.setAttribute('aria-expanded', 'true'); });
    if (!C('msgs').children.length) { chatStart(); stat('chat', ''); }
    var first = C('opts').querySelector('button'); if (first) { first.focus({ preventScroll: true }); }
    if (!D.fab && chatEl.scrollIntoView) { chatEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
  }
  function closeChat() {
    chatEl.hidden = true;
    var t = chatToggles();
    t.forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    if (t[0]) { t[0].focus(); }
  }

  function chatStart() {
    C('msgs').innerHTML = '';
    chat = { people: 0, kids: 0, occ: null, method: null, n: 0, g: 0 };
    bot(esc(D.texts.greeting || '¿Para cuántos sois?'));
    var list = [2, 4, 6, 8, 10].map(function (n) { return { l: n + ' personas', go: function () { chat.people = n; askKids(); } }; });
    list.unshift({ l: 'Solo yo', go: function () { chat.people = 1; chat.kids = 0; askOcc(); } });
    options(list);
  }
  function askKids() {
    bot('¿Hay niños entre ellos?');
    options([
      { l: 'No, todos adultos', go: function () { chat.kids = 0; askOcc(); } },
      { l: 'Sí, algún niño', go: function () { chat.kids = Math.max(1, Math.round(chat.people / 3)); askOcc(); } }
    ]);
  }
  function askOcc() {
    if (D.occasions.length === 1) { chat.occ = D.occasions[0]; askMethod(); return; }
    bot('¿Y qué plan tenéis?');
    options(D.occasions.map(function (o) { return { l: o.name, go: function () { chat.occ = o; askMethod(); } }; }));
  }
  function askMethod() {
    if (!D.tips.length) { chat.method = null; recommend(); return; }
    bot('¿Cómo lo vas a hacer?');
    options(D.tips.map(function (t) { return { l: t.label, go: function () { chat.method = t; recommend(); } }; }));
  }
  function chatNeed() { return need(chat.people - chat.kids, chat.kids, chat.occ ? chat.occ.m : 1); }
  function recommend() {
    var av = sizes.filter(function (s) { return s.available; }).map(function (s) { return s.g; });
    if (!av.length) { bot('Ahora mismo no nos queda ningún tamaño. ' + phonesText()); options([{ l: 'Empezar de nuevo', go: chatStart }]); return; }
    var k = chat.method ? chat.method.key : '';
    var g = (k === 'brasa' || k === 'horno') ? av[av.length - 1] : (k === 'sarten' ? av[0] : av[Math.floor((av.length - 1) / 2)]);
    var n = piecesFor(g, chatNeed());
    chat.n = n; chat.g = g;
    var s = sizeBy(g);
    bot('Para ' + (chat.people === 1 ? 'ti' : chat.people + ' personas') + (chat.kids ? ' (con ' + chat.kids + ' ' + (chat.kids === 1 ? 'niño' : 'niños') + ')' : '') +
      (chat.occ ? ', ' + esc(chat.occ.name.toLowerCase()) : '') + (chat.method ? ', ' + esc(chat.method.label.toLowerCase()) : '') +
      ', yo te pondría <b>' + n + ' ' + esc(pieceName(n)) + ' de unos ' + esc(kg(g)) + '</b>. Son ' + esc(eur(s.price * n)) + ', precio cerrado. Si sois de repetir, ' + (fem ? 'una' : 'uno') + ' más.');
    if (chat.method && chat.method.tip) { bot(esc(chat.method.tip)); }
    if (P.notes) { bot(esc(P.notes)); }
    stat('chat_end', n + ' × ' + kg(g));
    afterReco();
  }
  function afterReco() {
    var list = [
      { l: 'Añadir ' + chat.n + ' al carrito', solid: true, go: function () { chatAdd(chat.g, chat.n); } },
      { l: 'Prefiero otro tamaño', go: otherSize }
    ];
    if (D.info) { list.push({ l: '¿Qué tiene de especial?', go: function () { bot(esc(D.info)); afterReco(); } }); }
    if (D.faq.length || D.texts.phones) { list.push({ l: 'Tengo otra duda', go: askFaq }); }
    list.push({ l: 'Empezar de nuevo', go: chatStart });
    options(list);
  }
  function chatAdd(g, n) {
    state.size = g; state.qty = Math.min(n, sizeBy(g).stock || n); renderAll(true);
    addPieces(g, n, 'asistente').then(function (ok) {
      if (ok) { bot('Hecho, ya lo tienes en el carrito' + (useVac() ? ', al vacío' : '') + '. ¿Algo más?'); more(); } else { bot(esc(R('msg').textContent)); afterReco(); }
    });
  }
  function otherSize() {
    bot('Sin problema. Estas son las opciones:');
    var grams = chatNeed();
    options(sizes.filter(function (s) { return s.available; }).map(function (s) {
      var n = piecesFor(s.g, grams);
      return { l: n + ' × ~' + kg(s.g) + ' · ' + eur(s.price * n), go: function () { chat.n = n; chat.g = s.g; chatAdd(s.g, n); } };
    }).concat([{ l: 'Volver', go: afterReco }]));
  }
  function phonesText() { return D.texts.phones ? 'Llámanos o escríbenos al ' + esc(D.texts.phones) + ' y te lo contamos.' : 'Escríbenos y te lo contamos.'; }
  function askFaq() {
    bot('Dime qué te preocupa:');
    var list = D.faq.slice(0, 8).map(function (f) { return { l: f.q, go: function () { bot(esc(f.a)); afterReco(); } }; });
    list.push({ l: 'Es otra cosa', go: function () { bot(phonesText()); afterReco(); } });
    options(list);
  }
  function more() {
    var list = D.others.map(function (o) { return { l: 'Ver ' + o.name, go: function () { window.location.href = o.url; } }; });
    list.push({ l: 'Nada más, gracias', go: function () { bot('¡A disfrutarlo!'); options([{ l: 'Empezar de nuevo', go: chatStart }]); } });
    options(list);
  }

  /* ---------------- Eventos ---------------- */

  function renderAll(fireNative) {
    renderSizes(); renderQty(); renderPack(); renderSummary(); renderCalc();
    syncNative(!!fireNative);
  }

  root.addEventListener('click', function (e) {
    var t = e.target.closest('button'); if (!t || !root.contains(t)) { return; }
    var s;
    if (t.hasAttribute('data-g') && t.closest('[data-r="sizes"]')) {
      state.size = +t.getAttribute('data-g');
      s = sizeBy(state.size);
      if (s.stock < state.qty) { state.qty = Math.max(1, s.stock); }
      renderAll(true); scheduleShip(); stat('size', kg(state.size));
    } else if (t.getAttribute('data-r') === 'minus') {
      state.qty = Math.max(1, state.qty - 1); renderAll(); scheduleShip();
    } else if (t.getAttribute('data-r') === 'plus') {
      state.qty = Math.min(Math.min(99, sizeBy(state.size).stock || 99), state.qty + 1); renderAll(); scheduleShip();
    } else if (t.hasAttribute('data-n') && t.closest('[data-r="quick"]')) {
      state.qty = Math.min(+t.getAttribute('data-n'), sizeBy(state.size).stock || 99); renderAll(); scheduleShip(); stat('qty', String(state.qty));
    } else if (t.hasAttribute('data-k')) {
      state.pack = t.getAttribute('data-k'); renderAll(); scheduleShip(); if (state.pack === 'vacio') { stat('vacuum', ''); }
    } else if (t.hasAttribute('data-pack')) {
      addPack(+t.getAttribute('data-pack'));
    } else if (t.getAttribute('data-r') === 'add') {
      addPieces(state.size, state.qty, '');
    } else if (t.getAttribute('data-r') === 'open-calc') {
      var box = R('calc'); box.hidden = !box.hidden; t.setAttribute('aria-expanded', String(!box.hidden));
      if (!box.hidden) { renderCalc(); stat('calc', ''); }
    } else if (t.getAttribute('data-r') === 'open-chat') {
      if (chatEl && !chatEl.hidden) { closeChat(); } else if (chatEl) { openChat(); }
    } else if (t.hasAttribute('data-o')) {
      state.occ = +t.getAttribute('data-o'); renderCalc();
    } else if (t.hasAttribute('data-g') && t.hasAttribute('data-n') && t.closest('[data-r="recs"]')) {
      var g = +t.getAttribute('data-g'), n = +t.getAttribute('data-n');
      state.size = g; state.qty = n; renderAll(true);
      addPieces(g, n, 'calculadora');
    } else if (t.getAttribute('data-r') === 'ship-go') {
      scheduleShip(0); stat('ship', D.shipping.countryName);
    }
  });
  root.addEventListener('input', function (e) {
    if (e.target.matches('[data-r="adults"], [data-r="kids"]')) { renderCalc(); }
  });
  root.addEventListener('change', function (e) {
    if (e.target.matches('[data-r="prov"]')) {
      state.idState = +e.target.value || 0;
      if (state.idState) { scheduleShip(0); stat('ship', stateName()); } else { var r = R('ship-res'); if (r) { r.innerHTML = ''; } }
    }
  });

  // La plantilla vuelve a pintar trozos de la ficha al cambiar de combinación
  function onUpdated() {
    place(); hideNativeGroup();
    var q = $('#quantity_wanted'); if (q) { q.value = state.qty; }
  }

  function init() {
    place();
    if (!document.body.contains(root)) { return; }
    hideNativeGroup();
    renderAll(true);
    renderPacks();
    renderShipBox();
    if (D.showAssistant) { buildChat(); }
    if (window.prestashop && typeof window.prestashop.on === 'function') {
      window.prestashop.on('updatedProduct', onUpdated);
      window.prestashop.on('updateCart', onNativeAdd);
    }
    stat('view', '');
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
