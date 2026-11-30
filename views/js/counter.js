/**
 * josramostrador - página del mostrador: el carnicero atiende, pesa las piezas en la báscula
 * y las echa a la bolsa, que es el carrito de la tienda.
 *
 * @author josra
 */
(function () {
  'use strict';

  var D = window.jrmCounter;
  var root = document.getElementById('jrm-counter');
  if (!D || !root || !root.querySelector('[data-jrmc="trays"]')) { return; }

  function R(n) { return root.querySelector('[data-jrmc="' + n + '"]'); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  var fmt;
  try { fmt = new Intl.NumberFormat(D.locale || 'es-ES', { style: 'currency', currency: D.currency || 'EUR' }); } catch (e) { fmt = null; }
  function eur(n) { return fmt ? fmt.format(n) : (Math.round(n * 100) / 100).toFixed(2).replace('.', ',') + ' €'; }
  function num(n, d) { return Number(n).toFixed(d).replace('.', ','); }
  function wt(g) {
    g = Math.round(g);
    if (g >= 1000) { return String(Math.round(g / 10) / 100).replace('.', ',') + ' kg'; }
    return g + ' g';
  }
  function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function form(data) { var fd = new FormData(); Object.keys(data).forEach(function (k) { fd.append(k, data[k]); }); return fd; }
  function api(action, data) {
    data = data || {}; data.action = action; data.token = D.token; data.ajax = 1;
    return fetch(D.api, { method: 'POST', body: form(data), credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function stat(event, idProduct, label) {
    try {
      var fd = form({ action: 'stat', token: D.token, ajax: 1, id_product: idProduct || 0, event: event, label: label || '' });
      if (navigator.sendBeacon) { navigator.sendBeacon(D.api, fd); } else { fetch(D.api, { method: 'POST', body: fd, credentials: 'same-origin' }); }
    } catch (e) { /* nunca debe romper la página */ }
  }

  /* ---------------- Dibujos por si un producto no tiene foto ---------------- */
  var ART = {
    bone: '<svg viewBox="0 0 120 90"><defs><radialGradient id="jrmcM" cx="45%" cy="40%" r="70%"><stop offset="0" stop-color="#d2464a"/><stop offset=".7" stop-color="#a5262e"/><stop offset="1" stop-color="#7d1820"/></radialGradient></defs><path d="M14 46c0-21 20-36 46-36s48 13 48 33-18 36-48 36S14 67 14 46z" fill="#f3e2c7"/><path d="M22 46c0-17 16-29 38-29s40 11 40 27-15 29-40 29S22 63 22 46z" fill="url(#jrmcM)"/><path d="M34 40c8-3 14 2 22-1M70 34c6 2 10-1 16 2M40 58c7 1 12-3 19-1M72 56c5-2 10 1 15-1" stroke="#f7d9cf" stroke-width="1.4" fill="none" opacity=".55"/><path d="M57 14c4 0 6 2 6 5v52c0 3-2 5-6 5" stroke="#f1e8d8" stroke-width="7" fill="none" stroke-linecap="round"/></svg>',
    steak: '<svg viewBox="0 0 120 90"><defs><radialGradient id="jrmcS" cx="45%" cy="40%" r="70%"><stop offset="0" stop-color="#d2464a"/><stop offset=".7" stop-color="#a5262e"/><stop offset="1" stop-color="#7d1820"/></radialGradient></defs><path d="M12 48c0-20 20-32 48-32s48 10 48 28-20 32-48 32S12 66 12 48z" fill="#f3e2c7"/><path d="M18 50c0-17 18-27 42-27s40 7 40 22-17 26-40 26S18 64 18 50z" fill="url(#jrmcS)"/><ellipse cx="58" cy="46" rx="9" ry="6" fill="#f2d7c3" opacity=".7"/><path d="M30 42c10-4 16 4 24 0M66 58c8 2 14-2 22 1" stroke="#f7d9cf" stroke-width="1.3" fill="none" opacity=".55"/></svg>',
    round: '<svg viewBox="0 0 120 90"><defs><radialGradient id="jrmcB" cx="45%" cy="35%" r="70%"><stop offset="0" stop-color="#c0484a"/><stop offset="1" stop-color="#7a2228"/></radialGradient></defs><ellipse cx="44" cy="50" rx="26" ry="22" fill="#6b1d22"/><ellipse cx="44" cy="47" rx="25" ry="21" fill="url(#jrmcB)"/><ellipse cx="78" cy="44" rx="26" ry="22" fill="#6b1d22"/><ellipse cx="78" cy="41" rx="25" ry="21" fill="url(#jrmcB)"/></svg>'
  };
  function artOf(it) {
    if (it.img) { return '<img src="' + esc(it.img) + '" alt="" loading="lazy">'; }
    var p = it.profile || {};
    return p.bone ? ART.bone : (p.feminine ? ART.round : ART.steak);
  }

  /* ---------------- Datos ---------------- */
  var items = D.items || [];
  var packs = D.packs || [];
  var B = D.butcher || {};
  var busy = false;
  var T = { weigh: Math.max(300, (D.timing && D.timing.weigh) || 1500), ticket: Math.max(500, (D.timing && D.timing.ticket) || 2500) };
  function item(id) { for (var i = 0; i < items.length; i++) { if (items[i].id === id) { return items[i]; } } return null; }
  function pack(id) { for (var i = 0; i < packs.length; i++) { if (packs[i].id === id) { return packs[i]; } } return null; }
  function avail(it) { return it.sizes.filter(function (s) { return s.available; }); }
  function pieceName(it, n) { return n === 1 ? it.profile.singular : it.profile.plural; }
  function sizeName(s) { return (s.label ? s.label + ' · ' : '') + '~' + wt(s.g); }
  function short(t, n) { t = String(t || '').replace(/\s+/g, ' ').trim(); return t.length > n ? t.slice(0, n - 1).replace(/\s+\S*$/, '') + '…' : t; }

  /* ---------------- El carnicero ---------------- */
  var sayTimer;
  function say(html, choices) {
    clearInterval(sayTimer);
    var el = R('say'), ch = R('choices'), b = R('butcher'), i = 0;
    var tmp = document.createElement('div'); tmp.innerHTML = html;
    var plain = tmp.textContent;
    ch.innerHTML = ''; el.textContent = ''; b.classList.add('is-talk');
    sayTimer = setInterval(function () {
      i += 2; el.textContent = plain.slice(0, i);
      if (i >= plain.length) { clearInterval(sayTimer); el.innerHTML = html; b.classList.remove('is-talk'); showChoices(choices || []); }
    }, 16);
  }
  function showChoices(list) {
    var ch = R('choices');
    list.forEach(function (c, k) {
      var bt = document.createElement('button');
      bt.type = 'button';
      bt.className = 'jrmc-choice' + (c.main ? ' is-main' : '') + (c.ghost ? ' is-ghost' : '');
      bt.style.animationDelay = (k * 60) + 'ms';
      bt.textContent = c.l;
      bt.addEventListener('click', c.f);
      ch.appendChild(bt);
    });
  }
  function hello() {
    var h = new Date().getHours();
    return (h >= 6 && h < 14) ? '¡Buenos días!' : ((h >= 14 && h < 21) ? '¡Buenas tardes!' : '¡Buenas noches!');
  }
  function menu() {
    var list = [
      { l: 'Echo un vistazo', f: function () { say('Tú mismo. Toca cualquier pieza del mostrador y te la peso.', [{ l: 'Mejor ayúdame', ghost: 1, f: askPeople }]); } },
      { l: 'Somos varios, ¿cuánto me llevo?', main: 1, f: function () { stat('counter_chat', 0, 'comensales'); askPeople(); } },
      { l: '¿Qué me recomiendas?', f: function () { stat('counter_chat', 0, 'recomienda'); recommend(0); } }
    ];
    if (D.faq && D.faq.length) { list.push({ l: 'Tengo una pregunta', ghost: 1, f: function () { stat('counter_chat', 0, 'pregunta'); askFaq(); } }); }
    return list;
  }
  function greet() {
    say(esc(hello() + (B.name ? ' Soy ' + B.name + '.' : '') + ' ' + (B.ask || '¿Qué te pongo hoy?')), menu());
  }
  function again() { say('¿Algo más?', menu()); }

  function recommend(i) {
    var it = items[i];
    if (!it) { say('Dime tú qué te apetece y te lo peso.', menu()); return; }
    var av = avail(it);
    if (!av.length) { recommend(i + 1); return; }
    var s = av[Math.floor((av.length - 1) / 2)];
    var why = it.info ? short(it.info, 160) : (it.profile.notes ? short(it.profile.notes, 160) : 'Es de lo que más sale.');
    var list = [{ l: 'Pónmelo · 1 × ' + sizeName(s) + ' · ' + eur(s.price), main: 1, f: function () { put(it, s, 1, false, tray('p' + it.id)); } }];
    if (items[i + 1]) { list.push({ l: 'Otra cosa', f: function () { recommend(i + 1); } }); }
    list.push({ l: 'Volver', ghost: 1, f: greet });
    say('Hoy te diría <b>' + esc(it.name) + '</b>. ' + esc(why), list);
  }
  function askFaq() {
    var list = D.faq.slice(0, 8).map(function (q) { return { l: q.q, f: function () { say(esc(q.a), [{ l: 'Otra pregunta', f: askFaq }, { l: 'Volver', ghost: 1, f: again }]); } }; });
    if (B.phones) { list.push({ l: 'Prefiero llamar', ghost: 1, f: function () { say('Llámanos o escríbenos al ' + esc(B.phones) + ' y lo hablamos.', [{ l: 'Volver', ghost: 1, f: again }]); } }); }
    say('Pregunta, pregunta.', list);
  }
  function askPeople() {
    say('¿Cuántos vais a comer?', [1, 2, 3, 4, 6, 8, 10].map(function (n) {
      return { l: n === 1 ? 'Solo yo' : n + ' personas', f: function () { askPlan(n); } };
    }));
  }
  function askPlan(n) {
    var occ = D.occasions || [{ name: 'Comida normal', m: 1 }];
    if (occ.length === 1) { askWhat(n, occ[0]); return; }
    say('¿Y qué plan tenéis?', occ.map(function (o) { return { l: o.name, f: function () { askWhat(n, o); } }; }));
  }
  function askWhat(n, o) {
    var list = items.filter(function (it) { return avail(it).length; }).map(function (it) { return { l: it.name, f: function () { advise(n, o, it); } }; });
    if (!list.length) { say('Ahora mismo no me queda nada cortado. Vuelve en un rato.', []); return; }
    if (list.length === 1) { advise(n, o, items.filter(function (it) { return avail(it).length; })[0]); return; }
    say('Muy bien, ' + (n === 1 ? 'para ti' : n + ' de ' + esc(o.name.toLowerCase())) + '. ¿Qué ' + (n === 1 ? 'te' : 'os') + ' apetece?', list);
  }
  /** Piezas para cubrir los gramos de carne: redondea, pero nunca se queda por debajo del 90 % */
  function options(it, n, o) {
    var p = it.profile;
    var grams = n * p.gPerson * o.m;
    var gross = grams / (Math.max(1, p.yield) / 100);
    return {
      gross: gross,
      list: avail(it).map(function (s) {
        var q = Math.max(1, Math.round(gross / s.g));
        if (q * s.g < gross * 0.9) { q++; }
        return { s: s, q: q, off: Math.abs(q * s.g - gross) };
      }).sort(function (a, b) { return a.off - b.off; })
    };
  }
  function advise(n, o, it) {
    var op = options(it, n, o), x = op.list[0];
    var txt = (n === 1 ? 'Para ti necesitas' : 'Para ' + n + ' necesitáis') + ' unos <b>' + esc(wt(Math.round(op.gross / 50) * 50)) + '</b>' + (it.profile.bone && it.profile.yield < 100 ? ' contando el hueso' : '') +
      '. Yo ' + (n === 1 ? 'te' : 'os') + ' pondría <b>' + x.q + ' ' + esc(pieceName(it, x.q)) + ' de ' + esc(sizeName(x.s)) + '</b>, ~' + esc(wt(x.q * x.s.g)) + ' en total: ' +
      x.q + ' × ' + esc(eur(x.s.price)) + ' = <b>' + esc(eur(x.q * x.s.price)) + '</b>.';
    var list = [
      { l: 'Pónmelo · ' + eur(x.q * x.s.price), main: 1, f: function () { put(it, x.s, x.q, false, tray('p' + it.id)); } },
      { l: 'Uno más para repetir · ' + eur((x.q + 1) * x.s.price), f: function () { put(it, x.s, x.q + 1, false, tray('p' + it.id)); } }
    ];
    if (op.list[1]) {
      var y = op.list[1];
      list.push({ l: 'Mejor ' + y.q + ' × ' + sizeName(y.s) + ' · ' + eur(y.q * y.s.price), ghost: 1, f: function () { put(it, y.s, y.q, false, tray('p' + it.id)); } });
    }
    list.push({ l: 'Empezar de nuevo', ghost: 1, f: askPeople });
    say(txt, list);
  }

  /* ---------------- La vitrina ---------------- */
  function tray(key) { return root.querySelector('.jrmc-tray[data-k="' + key + '"]'); }
  function renderTrays() {
    var html = items.map(function (it) {
      var ok = avail(it).length > 0;
      return '<button type="button" class="jrmc-tray" data-k="p' + it.id + '"' + (ok ? '' : ' disabled') + '>' +
        '<div class="jrmc-plate' + (it.own ? ' is-own' : '') + '">' + artOf(it) + '</div>' +
        '<div class="jrmc-tag"><div class="jrmc-tag__n" title="' + esc(it.name) + '">' + esc(it.name) + '</div><div class="jrmc-tag__p">' + esc(eur(it.priceKg)) + '/kg</div>' +
        '<div class="jrmc-tag__s">' + (ok ? esc(it.sizes.map(function (s) { return wt(s.g); }).join(' · ')) : 'Agotado ahora mismo') + '</div></div></button>';
    }).join('');
    html += packs.map(function (pk) {
      return '<button type="button" class="jrmc-tray is-pack" data-k="k' + pk.id + '">' +
        '<div class="jrmc-plate">' + (pk.img ? '<img src="' + esc(pk.img) + '" alt="" loading="lazy">' : ART.steak) + '<span class="jrmc-ribbon">Pack</span></div>' +
        '<div class="jrmc-tag"><div class="jrmc-tag__n" title="' + esc(pk.name) + '">' + esc(pk.name) + '</div><div class="jrmc-tag__p">' + esc(eur(pk.price)) + '</div>' +
        '<div class="jrmc-tag__s">' + (pk.regular > pk.price ? 'Sueltos ' + esc(eur(pk.regular)) : pk.pieces + ' piezas') + '</div></div></button>';
    }).join('');
    R('trays').innerHTML = html;
    Array.prototype.forEach.call(root.querySelectorAll('.jrmc-tray'), function (el) {
      el.addEventListener('click', function () {
        if (busy) { return; }
        var k = el.getAttribute('data-k'), id = +k.slice(1);
        if (k.charAt(0) === 'p') { openPiece(item(id)); } else { openPack(pack(id)); }
      });
    });
  }

  /* ---------------- Hojas ---------------- */
  function openSheet(html, wide) {
    var sh = R('sheet'), top = sh.classList.contains('is-on') ? sh.scrollTop : 0; // al cambiar una opción no se vuelve arriba
    sh.innerHTML = '<div class="jrmc-grab"></div>' + html;
    sh.classList.toggle('is-wide', !!wide);
    sh.scrollTop = top;
    sh.classList.add('is-on'); R('veil').classList.add('is-on');
  }
  function closeSheet() { R('sheet').classList.remove('is-on'); R('veil').classList.remove('is-on'); }
  R('veil').addEventListener('click', closeSheet);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeSheet(); } });

  var sel = null;
  function openPiece(it) {
    if (!it) { return; }
    var av = avail(it);
    var def = av.filter(function (s) { return s.g === it.defaultSize; })[0] || av[Math.floor((av.length - 1) / 2)];
    sel = { it: it, s: def, q: 1, v: false };
    var tip = it.info || (it.tips && it.tips[0] ? it.tips[0].label + ': ' + it.tips[0].tip : '');
    say(tip ? esc(short(tip, 170)) : 'Buena elección. Dime el tamaño y cuántas te pongo.', []);
    drawPiece();
  }
  /** Para cuántas personas da una cantidad de carne, contando el hueso */
  /** Para cuántos da una pieza: lo que dijo el carnicero, o por los gramos por adulto */
  function persons(it, g) { var P = it.profile; return (P.persons && P.persons[g]) ? +P.persons[g] : g * (Math.max(1, P.yield) / 100) / Math.max(1, P.gPerson); }
  function personsText(x) {
    if (x < 0.75) { return 'medio plato'; }
    var r = Math.round(x);
    if (Math.abs(x - r) < 0.25) { return r === 1 ? '1 persona' : r + ' personas'; }
    return Math.floor(x) + '-' + Math.ceil(x) + ' personas';
  }
  function drawPiece() {
    var it = sel.it, s = sel.s, p = it.profile, q = sel.q, fem = !!p.feminine;
    var one = fem ? 'una' : 'uno', tol = D.tolerance || 10;
    var h = '<h3>' + esc(it.name) + '</h3><p class="jrmc-note">A ' + esc(eur(it.priceKg)) + ' el kilo · <a href="' + esc(it.url) + '">Ver la ficha</a></p>';

    h += '<div class="jrmc-sgrid"><div class="jrmc-smain">';
    h += '<div class="jrmc-lbl"><span class="jrmc-n">1</span> ¿De qué tamaño ' + (fem ? 'la' : 'lo') + ' quieres?</div><div class="jrmc-sizes">' + it.sizes.map(function (z, i) {
      return '<button type="button" class="jrmc-size' + (z === s ? ' is-on' : '') + '" data-i="' + i + '"' + (z.available ? '' : ' disabled') + '>' +
        '<b>' + esc(sizeName(z)) + '</b>' +
        (z.available ? '<span class="jrmc-size__p">' + esc(eur(z.price)) + ' ' + (fem ? 'cada una' : 'cada uno') + '</span><small>Da para ' + esc(personsText(persons(it, z.g))) + '</small>' : '<span class="jrmc-size__p">Agotado</span>') +
        '</button>';
    }).join('') + '</div>';

    h += '<div class="jrmc-lbl"><span class="jrmc-n">2</span> ¿Cuántos ' + esc(p.plural) + '?</div>' +
      '<div class="jrmc-row jrmc-row--q"><div class="jrmc-step"><button type="button" data-q="-1" aria-label="Uno menos">−</button><output>' + q + '</output><button type="button" data-q="1" aria-label="Uno más">+</button></div>' +
      '<div class="jrmc-qtxt">' + q + ' ' + esc(pieceName(it, q)) + ' de ~' + esc(wt(s.g)) + ' = <b>~' + esc(wt(q * s.g)) + '</b> de carne</div></div>';

    if (it.vacuum) {
      h += '<div class="jrmc-lbl"><span class="jrmc-n">3</span> ¿Cómo te ' + (fem ? 'las' : 'los') + ' envasamos?</div><div class="jrmc-packs">' +
        '<button type="button" class="jrmc-opt' + (!sel.v ? ' is-on' : '') + '" data-v="0"><b>Todo junto</b><small>En una bandeja, listo para la nevera</small><span>Sin coste</span></button>' +
        '<button type="button" class="jrmc-opt' + (sel.v ? ' is-on' : '') + '" data-v="1"><b>Al vacío, ' + one + ' a ' + one + '</b><small>Cada pieza en su bolsa. Ideal para congelar</small><span>+' + esc(eur(it.vacuum)) + ' por pieza</span></button></div>';
    }

    h += '</div><div class="jrmc-sside">';
    var meat = s.price * q, vac = sel.v ? it.vacuum * q : 0, lo = Math.round(s.g * (1 - tol / 100)), hi = Math.round(s.g * (1 + tol / 100));
    h += '<div class="jrmc-recap">' +
      '<p class="jrmc-recap__t">Te llevas <b>' + q + ' ' + esc(pieceName(it, q)) + ' de ~' + esc(wt(s.g)) + '</b>' + (q > 1 ? ' ' + (fem ? 'cada una' : 'cada uno') : '') + ' (~' + esc(wt(q * s.g)) + ' en total). Da para unas ' + esc(personsText(q * persons(it, s.g))) + '.</p>' +
      '<div class="jrmc-recap__row"><span>' + q + ' × ' + esc(eur(s.price)) + '</span><span>' + esc(eur(meat)) + '</span></div>' +
      (sel.v ? '<div class="jrmc-recap__row"><span>Al vacío, ' + q + ' × ' + esc(eur(it.vacuum)) + '</span><span>' + esc(eur(vac)) + '</span></div>' : '') +
      '<div class="jrmc-recap__tot"><span>Total</span><b>' + esc(eur(meat + vac)) + '</b></div>' +
      '<p class="jrmc-recap__n">Cada pieza pesa entre ' + esc(wt(lo)) + ' y ' + esc(wt(hi)) + ', porque se corta a mano. El precio de la carne es cerrado, aunque la pieza pese un poco más. ' + esc(shipNote()) + '</p>' +
      '</div>';
    h += '<button type="button" class="jrmc-btn jrmc-go--side" data-go>Pónmelo en la báscula · ' + esc(eur(meat + vac)) + '</button></div></div>';
    h += '<div class="jrmc-sfoot"><button type="button" class="jrmc-btn" data-go>Pónmelo en la báscula · ' + esc(eur(meat + vac)) + '</button></div>';
    openSheet(h, true);
    var sh = R('sheet');
    Array.prototype.forEach.call(sh.querySelectorAll('.jrmc-size'), function (b) { b.addEventListener('click', function () { sel.s = it.sizes[+b.getAttribute('data-i')]; sel.q = Math.min(sel.q, sel.s.stock || 99); drawPiece(); }); });
    Array.prototype.forEach.call(sh.querySelectorAll('[data-q]'), function (b) {
      b.addEventListener('click', function () { sel.q = Math.max(1, Math.min(Math.min(99, sel.s.stock || 99), sel.q + (+b.getAttribute('data-q')))); drawPiece(); });
    });
    Array.prototype.forEach.call(sh.querySelectorAll('[data-v]'), function (b) { b.addEventListener('click', function () { sel.v = b.getAttribute('data-v') === '1'; drawPiece(); }); });
    Array.prototype.forEach.call(sh.querySelectorAll('[data-go]'), function (b) { b.addEventListener('click', function () { closeSheet(); put(it, sel.s, sel.q, sel.v, tray('p' + it.id)); }); });
  }
  function openPack(pk) {
    if (!pk) { return; }
    var q = 1;
    function draw() {
      var it = item(pk.of), name = it ? pieceName(it, pk.pieces * q) : 'piezas', fem = it ? !!it.profile.feminine : true;
      var h = '<h3>' + esc(pk.name) + '</h3><p class="jrmc-note">Precio cerrado de pack · <a href="' + esc(pk.url) + '">Ver el pack</a></p>';
      h += '<div class="jrmc-sgrid"><div class="jrmc-smain">';
      h += '<div class="jrmc-lbl"><span class="jrmc-n">1</span> ¿Cuántos packs?</div><div class="jrmc-row jrmc-row--q"><div class="jrmc-step"><button type="button" data-q="-1" aria-label="Uno menos">−</button><output>' + q + '</output><button type="button" data-q="1" aria-label="Uno más">+</button></div>' +
        '<div class="jrmc-qtxt">Cada pack lleva ' + pk.pieces + ' ' + esc(it ? pieceName(it, pk.pieces) : 'piezas') + ' de ~' + esc(wt(pk.g)) + '</div></div>';
      h += '</div><div class="jrmc-sside">';
      h += '<div class="jrmc-recap"><p class="jrmc-recap__t">Te llevas <b>' + (pk.pieces * q) + ' ' + esc(name) + ' de ~' + esc(wt(pk.g)) + '</b> (~' + esc(wt(pk.pieces * q * pk.g)) + ' en total)' +
        (it ? '. Da para unas ' + esc(personsText(pk.pieces * q * persons(it, pk.g))) : '') + '.</p>' +
        '<div class="jrmc-recap__row"><span>' + q + ' × ' + esc(eur(pk.price)) + '</span><span>' + esc(eur(pk.price * q)) + '</span></div>' +
        (pk.regular > pk.price ? '<div class="jrmc-recap__row jrmc-recap__save"><span>' + (fem ? 'Sueltas' : 'Sueltos') + ' te costarían</span><span>' + esc(eur(pk.regular * q)) + '</span></div>' : '') +
        '<div class="jrmc-recap__tot"><span>Total</span><b>' + esc(eur(pk.price * q)) + '</b></div>' +
        (pk.regular > pk.price ? '<p class="jrmc-recap__n">Te ahorras ' + esc(eur((pk.regular - pk.price) * q)) + ' frente a comprar' + (fem ? 'las sueltas' : 'los sueltos') + '. El peso de cada pieza es aproximado; el precio, cerrado.</p>' : '<p class="jrmc-recap__n">El peso de cada pieza es aproximado; el precio, cerrado.</p>') + '</div>';
      h += '<button type="button" class="jrmc-btn jrmc-go--side" data-go>Pónmelo en la báscula · ' + esc(eur(pk.price * q)) + '</button></div></div>';
      h += '<div class="jrmc-sfoot"><button type="button" class="jrmc-btn" data-go>Pónmelo en la báscula · ' + esc(eur(pk.price * q)) + '</button></div>';
      openSheet(h, true);
      var sh = R('sheet');
      Array.prototype.forEach.call(sh.querySelectorAll('[data-q]'), function (b) { b.addEventListener('click', function () { q = Math.max(1, Math.min(20, q + (+b.getAttribute('data-q')))); draw(); }); });
      Array.prototype.forEach.call(sh.querySelectorAll('[data-go]'), function (b) { b.addEventListener('click', function () { closeSheet(); putPack(pk, q); }); });
    }
    say('Este pack sale más a cuenta que las piezas sueltas.', []);
    draw();
  }

  /* ---------------- Carrito de la tienda ---------------- */
  function postCart(idProduct, ipa, qty) {
    var data = { token: D.token, id_product: idProduct, id_product_attribute: ipa, qty: qty, add: 1, action: 'update', ajax: 1 };
    var body = Object.keys(data).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(data[k]); }).join('&');
    return fetch(D.cartUrl, {
      method: 'POST', credentials: 'same-origin', body: body,
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', Accept: 'application/json, text/javascript, */*; q=0.01', 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); }).then(function (resp) {
      if (resp && resp.hasError) { throw new Error((resp.errors && resp.errors.join ? resp.errors.join(' ') : '') || 'No se ha podido añadir a la bolsa.'); }
      return resp;
    });
  }
  /** Añade a la bolsa; si hay vacío, lo apunta igual que la ficha. Devuelve la bolsa actualizada. */
  function addToCart(idProduct, ipa, qty, vac) {
    return postCart(idProduct, ipa, qty).then(function () {
      return vac ? api('vacuum', { id_product: idProduct, ipa: ipa, qty: qty }) : { ok: true };
    }).then(function (r) {
      var warn = (r && !r.ok) ? ('Añadido, pero no he podido apuntar el envasado al vacío: ' + (r.error || '') + ' Avísanos en el pedido.') : '';
      return api('cart').then(function (c) { return { cart: c && c.cart, warn: warn }; });
    });
  }

  /* ---------------- Báscula y bolsa ---------------- */
  function rect(el) { return el.getBoundingClientRect(); }
  function fly(html, from, to, w, scaleTo, dur) {
    var f = document.createElement('div');
    f.className = 'jrmc-fly'; f.innerHTML = html;
    f.style.width = w + 'px'; f.style.left = (from.left + from.width / 2 - w / 2) + 'px'; f.style.top = (from.top + from.height / 2 - w * 0.375) + 'px';
    document.body.appendChild(f);
    var dx = (to.left + to.width / 2) - (from.left + from.width / 2), dy = (to.top + to.height / 2) - (from.top + from.height / 2);
    if (!f.animate) { f.remove(); return Promise.resolve(); }
    var a = f.animate([
      { transform: 'translate(0,0) scale(1) rotate(0)' },
      { transform: 'translate(' + dx * 0.5 + 'px,' + (dy * 0.5 - 70) + 'px) scale(' + ((1 + scaleTo) / 2) + ') rotate(-12deg)', offset: 0.5 },
      { transform: 'translate(' + dx + 'px,' + dy + 'px) scale(' + scaleTo + ') rotate(0)' }
    ], { duration: dur, easing: 'cubic-bezier(.3,.6,.4,1)' });
    return new Promise(function (r) { a.onfinish = function () { f.remove(); r(); }; a.oncancel = a.onfinish; });
  }
  function countUp(g, money, perKg, ms) {
    return new Promise(function (r) {
      var t0 = performance.now();
      R('kv').textContent = perKg ? 'a ' + eur(perKg) + '/kg · peso aproximado' : 'precio del pack';
      (function step(t) {
        var k = Math.min(1, (t - t0) / ms), e = 1 - Math.pow(1 - k, 3);
        var jitter = k < 1 ? (Math.random() - 0.5) * 0.03 * g * (1 - k) : 0;
        R('wv').textContent = '~' + num(Math.max(0, g * e + jitter) / 1000, 3);
        R('pv').textContent = num(money * e, 2);
        if (k < 1) { requestAnimationFrame(step); } else { r(); }
      })(t0);
    });
  }
  function resetScale() {
    R('pan').innerHTML = ''; R('ticket').classList.remove('is-on');
    R('wv').textContent = '0,000'; R('pv').textContent = '0,00'; R('kv').textContent = '€/kg —';
  }
  function small() { return window.matchMedia && window.matchMedia('(max-width:991px)').matches; }

  /**
   * La escena completa: la pieza vuela a la báscula, se pesa, sale la etiqueta y cae en la bolsa.
   * La petición al carrito va a la vez; si falla, la pieza se queda fuera de la bolsa y se dice por qué.
   */
  function scene(o) {
    if (busy) { return; }
    busy = true;
    var pan = R('pan');
    var from = o.src ? rect(o.src.querySelector('.jrmc-plate')) : rect(R('say'));
    var req = o.add().then(function (r) { return { ok: true, r: r }; }, function (e) { return { ok: false, e: e }; });
    var phrases = ['Mira qué pieza. ', 'Esta te la escojo yo. ', 'Aquí la tienes. '];
    say(phrases[Math.floor(Math.random() * phrases.length)] + 'Te lo peso...', []);
    fly(o.art, from, rect(pan), Math.max(60, from.width * 0.8), small() ? 0.4 : 0.9, 650).then(function () {
      pan.innerHTML = o.art + (o.q > 1 ? '<span class="jrmc-x">×' + o.q + '</span>' : '');
      pan.classList.add('is-bump'); setTimeout(function () { pan.classList.remove('is-bump'); }, 200);
      return countUp(o.g, o.money, o.perKg, T.weigh);
    }).then(function () {
      return req;
    }).then(function (res) {
      if (!res.ok) {
        resetScale();
        say(esc(res.e && res.e.message ? res.e.message : 'No he podido ponerlo en la bolsa. Recarga la página e inténtalo de nuevo.'), menu());
        busy = false;
        return null;
      }
      say(o.line, []);
      R('ticket').innerHTML = o.ticket + '<i></i>';
      R('ticket').classList.add('is-on');
      return wait(T.ticket).then(function () {
        var pr = rect(pan);
        pan.innerHTML = ''; R('ticket').classList.remove('is-on');
        return fly(o.art, pr, rect(R('bagbtn')), small() ? 56 : 100, 0.3, 600);
      }).then(function () {
        var bag = R('bagbtn');
        bag.classList.remove('is-bump'); void bag.offsetWidth; bag.classList.add('is-bump');
        resetScale();
        if (res.r && res.r.cart) { cart = res.r.cart; }
        refresh();
        quietCartRefresh();
        busy = false;
        var left = cart.freeLeft;
        say((res.r && res.r.warn ? esc(res.r.warn) + ' ' : '') + 'Ya está en la bolsa. Llevas <b>' + esc(eur(cart.total)) + '</b>' +
          (SHIP.bar && cart.free > 0 ? (left > 0 ? '. Te faltan ' + esc(eur(left)) + ' para los portes gratis.' : ' y los portes te salen gratis.') : '.') + ' ¿Algo más?', [
          { l: 'Nada más, a pagar', main: 1, f: openBag },
          { l: 'Somos varios, ¿cuánto me llevo?', f: askPeople },
          { l: 'Sigo mirando', ghost: 1, f: function () { say('Tú tranquilo, toca lo que te guste.', []); } }
        ]);
      });
    });
  }
  function put(it, s, q, v, src) {
    var tot = s.price * q, vac = v ? it.vacuum * q : 0;
    scene({
      src: src, art: artOf(it), q: q, g: s.g * q, money: tot, perKg: it.priceKg,
      add: function () { return addToCart(it.id, s.ipa, q, v); },
      line: q + ' × ~' + esc(wt(s.g)) + ' a ' + esc(eur(it.priceKg)) + '/kg: <b>' + esc(eur(tot)) + '</b>, ni un céntimo más' + (v ? '. Y te ' + (it.profile.feminine ? 'las' : 'los') + ' envaso al vacío ' + (it.profile.feminine ? 'una a una' : 'uno a uno') + '.' : '.'),
      ticket: '<b>' + esc(it.name) + '</b>' + q + ' × ~' + esc(wt(s.g)) + '<br>' + esc(eur(it.priceKg)) + '/kg' + (v ? '<br>Al vacío × ' + q : '') + '<br>Importe: ' + esc(eur(tot + vac))
    });
    stat('counter_add', it.id, q + ' × ' + wt(s.g) + (v ? ' al vacío' : ''));
  }
  function putPack(pk, q) {
    var it = item(pk.of);
    scene({
      src: tray('k' + pk.id), art: pk.img ? '<img src="' + esc(pk.img) + '" alt="">' : (it ? artOf(it) : ART.steak), q: q, g: pk.g * pk.pieces * q, money: pk.price * q, perKg: 0,
      add: function () { return addToCart(pk.id, 0, q, false); },
      line: q + ' × ' + esc(pk.name) + ': <b>' + esc(eur(pk.price * q)) + '</b>.',
      ticket: '<b>' + esc(pk.name) + '</b>' + q + ' × pack<br>Importe: ' + esc(eur(pk.price * q))
    });
    stat('counter_add', pk.of, 'pack: ' + pk.name);
  }

  /**
   * Actualiza el carrito de la cabecera sin que la plantilla abra su ventana de "producto añadido":
   * esa ventana solo sale con linkAction 'add-to-cart'.
   */
  function quietCartRefresh() {
    if (window.prestashop && typeof window.prestashop.emit === 'function') {
      try { window.prestashop.emit('updateCart', { reason: { linkAction: 'refresh' }, resp: {} }); } catch (e) { /* nada */ }
    }
    setTimeout(closeCartModal, 400);
    setTimeout(closeCartModal, 1200);
  }
  function closeCartModal() {
    var m = document.getElementById('blockcart-modal');
    if (m && window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) { try { window.jQuery(m).modal('hide'); } catch (e) { /* nada */ } }
  }

  var cart = D.cart || { lines: [], total: 0, count: 0, free: 0, freeLeft: 0 };
  var SHIP = D.ship || { free: cart.free, bar: 1, notice: '' };
  function shipNote() { return 'Más el transporte' + (SHIP.free > 0 ? ', gratis desde ' + eur(SHIP.free) : '') + '.' + (SHIP.notice ? ' ' + SHIP.notice : ''); }
  function refresh() {
    R('tot').textContent = eur(cart.total || 0);
    R('badge').textContent = cart.count || 0;
    R('free').textContent = !SHIP.bar ? '' : cart.free > 0 ? (cart.freeLeft > 0 ? 'Portes gratis desde ' + eur(cart.free) + ' · te faltan ' + eur(cart.freeLeft) : 'Portes gratis') : '';
  }
  function openBag() {
    var h = '<h3>Tu bolsa</h3>';
    if (!cart.lines || !cart.lines.length) {
      openSheet(h + '<p class="jrmc-note">Todavía no te he puesto nada. Toca una pieza del mostrador.</p><button type="button" class="jrmc-btn is-ghost" data-close>Seguir comprando</button>');
      R('sheet').querySelector('[data-close]').addEventListener('click', closeSheet);
      return;
    }
    h += '<ul class="jrmc-lines">' + cart.lines.map(function (l, i) {
      return '<li><div><div class="jrmc-nm">' + esc(l.name) + '</div><div class="jrmc-dt">' + l.qty + ' ×' + (l.attr ? ' ' + esc(l.attr) : '') + '</div></div>' +
        '<div class="jrmc-pr">' + esc(eur(l.total)) + (l.vac ? '' : '<button type="button" class="jrmc-rm" data-i="' + i + '">Quitar</button>') + '</div></li>';
    }).join('') + '</ul>';
    if (SHIP.bar && cart.free > 0) {
      var pct = Math.min(100, cart.total / cart.free * 100);
      h += '<div class="jrmc-freebar">' + (cart.freeLeft > 0 ? 'Te faltan ' + esc(eur(cart.freeLeft)) + ' para los portes gratis.' : 'Los portes te salen gratis.') + '<span><i style="width:' + pct.toFixed(0) + '%"></i></span></div>';
    }
    h += '<div class="jrmc-sum"><div class="jrmc-sum__d">Total de los productos, IVA incluido. ' + esc(shipNote()) + ' Los portes exactos se ven al pagar.</div><div class="jrmc-sum__t">' + esc(eur(cart.total)) + '</div></div>';
    h += '<a class="jrmc-btn" href="' + esc(D.orderUrl) + '">Pasar por caja</a><div class="jrmc-gap"></div><a class="jrmc-btn is-ghost" href="' + esc(D.cartPage) + '">Ver el carrito</a><div class="jrmc-gap"></div><button type="button" class="jrmc-btn is-ghost" data-close>Seguir comprando</button>';
    openSheet(h);
    var sh = R('sheet');
    sh.querySelector('[data-close]').addEventListener('click', closeSheet);
    Array.prototype.forEach.call(sh.querySelectorAll('.jrmc-rm'), function (b) {
      b.addEventListener('click', function () {
        var l = cart.lines[+b.getAttribute('data-i')];
        b.disabled = true; b.textContent = 'Quitando…';
        api('remove', { id_product: l.id, ipa: l.ipa }).then(function (r) {
          if (r && r.ok && r.cart) { cart = r.cart; }
          refresh(); openBag();
          quietCartRefresh();
        }).catch(function () { b.disabled = false; b.textContent = 'Quitar'; });
      });
    });
  }
  R('bagbtn').addEventListener('click', openBag);
  R('checkout').addEventListener('click', openBag);

  /* ---------------- Botones flotantes de otros módulos (WhatsApp, chats...) ---------------- */
  // En el mostrador estorban a la báscula y a la bolsa. Se respetan la cabecera fija, las ventanas
  // abiertas y el botón de las cookies, que tiene que seguir a mano.
  var KEEP = /cookie|consent|gdpr|rgpd|cmp|didomi|onetrust|iubenda|tarteaucitron|cookiebot|lgcookies|modal|backdrop/i;
  function keep(el) {
    for (var n = el; n && n !== document.body; n = n.parentElement) {
      var id = (n.id || '') + ' ' + (typeof n.className === 'string' ? n.className : '');
      if (KEEP.test(id) || n.tagName === 'HEADER' || /(^|\s|-)header/i.test(id)) { return true; }
    }
    return false;
  }
  var scans = 0, scanTimer = null;
  function hideFloats() {
    scanTimer = null;
    if (++scans > 40) { return; }
    var vw = window.innerWidth || document.documentElement.clientWidth;
    Array.prototype.forEach.call(document.body.getElementsByTagName('*'), function (el) {
      if (el.hasAttribute('data-jrmc-hidden') || root.contains(el) || el.contains(root) || /jrmc-/.test(typeof el.className === 'string' ? el.className : '')) { return; }
      var cs = window.getComputedStyle(el);
      if (cs.position !== 'fixed' || cs.display === 'none') { return; }
      var r = el.getBoundingClientRect();
      if (r.top <= 2 && r.width >= vw * 0.9) { return; } // cabecera o barra fija de arriba
      if (keep(el)) { return; }
      el.setAttribute('data-jrmc-hidden', '1');
      el.style.setProperty('display', 'none', 'important');
    });
  }
  function scheduleHide() { if (!scanTimer) { scanTimer = setTimeout(hideFloats, 400); } }
  if (D.hideFloats) {
    hideFloats();
    [1000, 3000, 6000].forEach(function (ms) { setTimeout(hideFloats, ms); });
    if (window.MutationObserver) {
      var mo = new MutationObserver(function (list) {
        for (var i = 0; i < list.length; i++) { if (list[i].addedNodes.length) { scheduleHide(); return; } }
      });
      mo.observe(document.body, { childList: true, subtree: true });
      setTimeout(function () { mo.disconnect(); }, 30000);
    }
  }

  renderTrays();
  refresh();
  greet();
})();
