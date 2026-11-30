/**
 * josramostrador - cuestionario del carnicero, paso a paso.
 * Todo se guarda solo en la tienda mientras escribe; puede seguir otro día o desde otro aparato.
 *
 * @author josra
 */
(function () {
  'use strict';

  var B = window.jrsBoot || {};
  var root = document.getElementById('jrs');
  if (!root) { return; }
  function S(n) { return root.querySelector('[data-s="' + n + '"]'); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isNaN(n) ? 0 : n; }
  function eur(n) { return (Math.round(n * 100) / 100).toFixed(2).replace('.', ',') + ' €'; }
  function wt(g) {
    g = Math.round(g);
    if (g >= 1000) { return String(Math.round(g / 10) / 100).replace('.', ',') + ' kg'; }
    return g + ' g';
  }
  function cap(s) { s = String(s || ''); return s.charAt(0).toUpperCase() + s.slice(1); }
  function lower(s) { return String(s || '').toLowerCase(); }

  /* ---------------- Datos ---------------- */
  var D = B.data && typeof B.data === 'object' ? B.data : {};
  D.rev = D.rev || 0;
  D.meats = D.meats || [];
  D.occ = D.occ || [];
  D.faq = D.faq || [];
  D.shop = D.shop || {};
  D.at = D.at || 'intro';
  var METHODS = (B.methods && B.methods.length === 4) ? B.methods : ['A la brasa', 'A la plancha', 'En sartén', 'Al horno'];
  var TIPKEYS = ['brasa', 'plancha', 'sarten', 'horno'];

  function meat(i) {
    var m = D.meats[i];
    if (!m) { return null; }
    m.sizes = m.sizes || [];
    m.tips = m.tips || {};
    m.packs = m.packs || [];
    return m;
  }
  function pluralOf(s) {
    s = String(s || '').trim();
    if (!s) { return ''; }
    var map = { 'ón': 'ones', 'án': 'anes', 'én': 'enes', 'ín': 'ines', 'és': 'eses' };
    var end2 = s.slice(-2);
    if (map[end2]) { return s.slice(0, -2) + map[end2]; }
    if (/[aeiouáéó]$/i.test(s)) { return s + 's'; }
    if (/z$/i.test(s)) { return s.slice(0, -1) + 'ces'; }
    return s + 'es';
  }
  function sizeG(z) {
    if (z.mode === 'g') { return Math.max(0, Math.round(num(z.g))); }
    var n = Math.max(1, num(z.n) || 1), ref = num(z.ref) || 1000;
    return Math.round(ref / n / 5) * 5;
  }
  function sizes(m) {
    var seen = {};
    return m.sizes.map(function (z) { return { g: sizeG(z), label: z.label || '' }; })
      .filter(function (z) { if (z.g <= 0 || seen[z.g]) { return false; } seen[z.g] = 1; return true; }).sort(function (a, b) { return a.g - b.g; });
  }
  function piece(m, n) { return n === 1 ? (m.singular || lower(m.name)) : (m.plural || pluralOf(m.singular || lower(m.name))); }
  function yieldOf(m) { return m.bone ? Math.max(1, 100 - (num(m.bonePct) || 0)) : 100; }
  function priceOf(m, g) { return Math.round(num(m.price) * g / 10) / 100; }
  function personsText(x) {
    if (x < 0.75) { return 'medio plato'; }
    var r = Math.round(x);
    if (Math.abs(x - r) < 0.25) { return r === 1 ? '1 persona' : r + ' personas'; }
    return Math.floor(x) + '-' + Math.ceil(x) + ' personas';
  }
  /** Para cuántos da una pieza: lo que dice el carnicero tamaño a tamaño */
  function persons(m, g) { var p = m.persons && num(m.persons[g]); return p > 0 ? p : g * (yieldOf(m) / 100) / Math.max(1, num(m.gPerson) || 250); }
  function halves(x) { x = Math.round(x * 2) / 2; return String(x).replace('.', ','); }

  /* ---------------- Guardado en la tienda ---------------- */
  var saveTimer = null, saving = false, again = false;
  function status(t, err) { var el = S('saved'); el.textContent = t; el.className = 'jrs-top__s' + (err ? ' is-err' : ''); }
  function touch() { D.rev++; status('Guardando…'); clearTimeout(saveTimer); saveTimer = setTimeout(save, 700); }
  function save() {
    clearTimeout(saveTimer);
    if (saving) { again = true; return Promise.resolve(); }
    saving = true;
    var body = new URLSearchParams();
    body.append('action', 'save'); body.append('ajax', '1'); body.append('data', JSON.stringify(D));
    return fetch(B.save, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (r && r.ok) { status('Guardado ' + (r.at || '') + ' ✓'); }
        else if (r && r.stale && r.data) {
          D = r.data; status('Cargado lo último que guardaste en otro aparato'); render();
        } else { status((r && r.error) || 'No se ha podido guardar. Revisa la conexión.', true); }
      })
      .catch(function () { status('Sin conexión: no se ha guardado. Vuelve a intentarlo.', true); })
      .then(function () { saving = false; if (again) { again = false; save(); } });
  }
  window.addEventListener('beforeunload', function () {
    if (saveTimer && navigator.sendBeacon) {
      var fd = new FormData(); fd.append('action', 'save'); fd.append('ajax', '1'); fd.append('data', JSON.stringify(D));
      navigator.sendBeacon(B.save, fd);
    }
  });

  /* ---------------- Pantallas ---------------- */
  var MEAT_STEPS = ['name', 'piece', 'sizes', 'margin', 'bone', 'person', 'price', 'vac', 'tips', 'info', 'summary'];
  var GEN_STEPS = ['occ', 'child', 'faq', 'shop', 'end'];

  function parse(id) {
    var m = /^m(\d+)-(\w+)$/.exec(id);
    return m ? { meat: +m[1], step: m[2] } : { step: id };
  }
  function nextOf(id) {
    var p = parse(id);
    if (id === 'intro') { return 'pick'; }
    if (id === 'pick') { return 'occ'; }
    if (p.meat != null) {
      var k = MEAT_STEPS.indexOf(p.step);
      return k < MEAT_STEPS.length - 1 ? 'm' + p.meat + '-' + MEAT_STEPS[k + 1] : 'pick';
    }
    var g = GEN_STEPS.indexOf(id);
    return g >= 0 && g < GEN_STEPS.length - 1 ? GEN_STEPS[g + 1] : id;
  }
  function prevOf(id) {
    var p = parse(id);
    if (id === 'intro') { return null; }
    if (id === 'pick') { return 'intro'; }
    if (p.meat != null) {
      var k = MEAT_STEPS.indexOf(p.step);
      return k > 0 ? 'm' + p.meat + '-' + MEAT_STEPS[k - 1] : 'pick';
    }
    var g = GEN_STEPS.indexOf(id);
    return g > 0 ? GEN_STEPS[g - 1] : 'pick';
  }
  function go(id) {
    if (!id) { return; }
    if (D.ret && (id === D.ret || id === 'pick' || parse(id).meat !== parse(D.ret).meat)) { delete D.ret; }
    D.at = id; touch(); save(); render();
    window.scrollTo(0, 0);
  }

  /* Piezas de interfaz */
  function chips(name, opts, val) {
    return '<div class="jrs-chips">' + opts.map(function (o) {
      return '<button type="button" class="jrs-chip' + (String(o.v) === String(val) ? ' is-on' : '') + '" data-chip="' + esc(name) + '" data-v="' + esc(o.v) + '">' + esc(o.l) + '</button>';
    }).join('') + '</div>';
  }
  function stepper(name, val, unit) {
    return '<div class="jrs-step"><button type="button" data-st="' + esc(name) + '" data-d="-1" aria-label="Menos">−</button>' +
      '<span><b>' + esc(val) + '</b>' + (unit ? ' ' + esc(unit) : '') + '</span><button type="button" data-st="' + esc(name) + '" data-d="1" aria-label="Más">+</button></div>';
  }
  function input(name, val, ph, type) {
    return '<input class="jrs-in" type="text"' + (type === 'num' ? ' inputmode="decimal"' : '') + ' data-in="' + esc(name) + '" value="' + esc(val == null ? '' : val) + '" placeholder="' + esc(ph || '') + '">';
  }
  function area(name, val, ph) {
    return '<textarea class="jrs-in jrs-area" rows="3" data-in="' + esc(name) + '" placeholder="' + esc(ph || '') + '">' + esc(val || '') + '</textarea>';
  }
  function preview(html) { return '<div class="jrs-prev"><div class="jrs-prev__t">Así lo verá el cliente</div>' + html + '</div>'; }
  function q(title, help) { return '<h1 class="jrs-q">' + title + '</h1>' + (help ? '<p class="jrs-help">' + help + '</p>' : ''); }
  function crumb(m) { return '<div class="jrs-crumb">' + esc(m.name || 'Carne nueva') + '</div>'; }

  /* Cada pantalla: html + qué hacer con cada control */
  var screens = {};
  var handlers = {}; // por pantalla: chip(name, v), step(name, d), input(name, value, el)

  screens.intro = function () {
    return q('¡Hola!' + (D.who ? ' ' + esc(D.who) : ''), 'Vamos a contar cómo trabajas, carne por carne, para que la tienda venda las piezas como tú las cortas. No hay respuestas malas: pon lo que haces de verdad.') +
      '<div class="jrs-lbl">¿Cómo te llamas?</div>' + input('who', D.who, 'Ej: Paco') +
      '<ul class="jrs-list"><li>Se guarda solo mientras escribes.</li><li>Puedes dejarlo y seguir otro día, desde el móvil o el ordenador, con este mismo enlace.</li><li>Si te equivocas, dale a <b>Atrás</b>.</li></ul>';
  };
  handlers.intro = { input: function (n, v) { D.who = v; } };

  screens.pick = function () {
    var h = q('¿Con qué carne seguimos?', 'Toca una para contarnos cómo la cortas. Cuando acabes una, vuelves aquí y eliges la siguiente.');
    h += '<div class="jrs-meats">' + D.meats.map(function (m, i) {
      var st = m.done ? 'Hecha ✓' : (m.sizes && m.sizes.length ? 'A medias' : 'Sin empezar');
      return '<button type="button" class="jrs-meat' + (m.done ? ' is-done' : '') + '" data-meat="' + i + '"><b>' + esc(m.name || 'Sin nombre') + '</b><span>' + st + '</span></button>';
    }).join('') + '</div>';
    h += '<div class="jrs-lbl">¿Falta alguna? Escríbela</div><div class="jrs-row">' + input('newmeat', '', 'Ej: Solomillo') + '<button type="button" class="jrs-btn jrs-btn--sm" data-act="addmeat">Añadir</button></div>';
    var done = D.meats.filter(function (m) { return m.done; }).length;
    h += '<p class="jrs-help">' + done + ' de ' + D.meats.length + ' hechas. Cuando estén todas, dale a <b>Siguiente</b> y te hago unas pocas preguntas generales.</p>';
    return h;
  };
  handlers.pick = {
    meat: function (i) { var m = meat(i); go('m' + i + '-' + (m.done ? 'ask' : 'name')); },
    act: function (a) {
      if (a !== 'addmeat') { return; }
      var el = root.querySelector('[data-in="newmeat"]'), v = el ? el.value.trim() : '';
      if (!v) { if (el) { el.focus(); } return; }
      D.meats.push({ name: cap(v) });
      go('m' + (D.meats.length - 1) + '-name');
    },
    input: function () {}
  };

  /* --- Por cada carne --- */
  function meatScreen(step, fn, hd) { screens[step] = fn; handlers[step] = hd; }

  meatScreen('ask', function (m) {
    return crumb(m) + q('¿Quieres modificar algo de ' + esc(lower(m.name)) + '?', 'Esta carne ya la tienes hecha. Si dices que sí, te vuelvo a hacer las preguntas con lo que ya pusiste: solo cambias lo que quieras y das a Siguiente.') +
      '<button type="button" class="jrs-btn jrs-btn--big" data-act="yes">Sí, quiero modificar algo</button>' +
      '<button type="button" class="jrs-btn jrs-btn--ghost jrs-btn--big" data-act="no">No, volver a la lista</button>';
  }, {
    act: function (a) {
      var p = parse(D.at);
      if (a === 'yes') { go('m' + p.meat + '-name'); }
      if (a === 'no') { go('pick'); }
    }
  });

  meatScreen('name', function (m) {
    return crumb(m) + q('¿Qué carne es?', 'Como la llamas en el mostrador.') + input('name', m.name, 'Ej: Solomillo de vaca') +
      preview('<div class="jrs-card"><b>' + esc(m.name || '…') + '</b></div>');
  }, { input: function (n, v, m) { m.name = v; } });

  meatScreen('piece', function (m) {
    if (!m.singular) { m.singular = lower(m.name).split(' ')[0]; m.plural = pluralOf(m.singular); m.fem = /a$/.test(m.singular); }
    return crumb(m) + q('¿Cómo llamas a cada pieza?', 'Lo que se lleva el cliente: un chuletón, un filete, un medallón, una hamburguesa…') +
      '<div class="jrs-lbl">Una</div>' + input('singular', m.singular, 'Ej: medallón') +
      '<div class="jrs-lbl">Varias</div>' + input('plural', m.plural, 'Ej: medallones') +
      '<div class="jrs-lbl">Se dice…</div>' + chips('fem', [{ v: 0, l: 'un ' + (m.singular || 'medallón') }, { v: 1, l: 'una ' + (m.singular || 'hamburguesa') }], m.fem ? 1 : 0) +
      preview('<div class="jrs-card">Te llevas <b>2 ' + esc(piece(m, 2)) + '</b>. Cada ' + (m.fem ? 'una' : 'uno') + ' lleva su precio cerrado.</div>');
  }, {
    input: function (n, v, m) { if (n === 'singular') { var auto = !m.plural || m.plural === pluralOf(m.singular); m.singular = v; if (auto) { m.plural = pluralOf(v); var p = root.querySelector('[data-in="plural"]'); if (p) { p.value = m.plural; } } } else { m.plural = v; } },
    chip: function (n, v, m) { m.fem = v === '1'; return true; }
  });

  var WEIGHTS = [100, 125, 150, 200, 250, 300, 350, 400, 500, 600, 700, 800, 1000, 1200, 1500, 2000];
  /** Cada tamaño: "de este peso saco N piezas". Lo de versiones anteriores se pasa a esa forma. */
  function refsOf(m) {
    m.sizes = m.sizes.map(function (z) {
      return z.mode === 'g' ? { mode: 'ref', ref: Math.round(num(z.g)), n: 1, label: z.label || '' } : { mode: 'ref', ref: num(z.ref) || 1000, n: Math.max(1, Math.round(num(z.n)) || 1), label: z.label || '' };
    }).filter(function (z) { return z.ref > 0; });
    return m.sizes;
  }
  function refIndex(m, w) { for (var i = 0; i < m.sizes.length; i++) { if (m.sizes[i].ref === w) { return i; } } return -1; }
  meatScreen('sizes', function (m) {
    var zs = refsOf(m), list = WEIGHTS.slice();
    zs.forEach(function (z) { if (list.indexOf(z.ref) < 0) { list.push(z.ref); } });
    list.sort(function (a, b) { return a - b; });
    var h = crumb(m) + q('¿Cuántos ' + esc(piece(m, 2)) + ' sacas?', 'Toca un peso que conozcas y <b>debajo pon cuántos ' + esc(piece(m, 2)) + ' te salen</b> de ese peso. Si sale uno solo, deja el 1. Si cortas de varios tamaños, toca otro peso y haz lo mismo.');
    h += '<div class="jrs-wts">' + list.map(function (w) {
      var i = refIndex(m, w);
      if (i < 0) {
        return '<button type="button" class="jrs-wt" data-act="tg" data-g="' + w + '" aria-pressed="false"><i></i><b>' + esc(wt(w)) + '</b></button>';
      }
      var z = m.sizes[i], g = sizeG(z);
      return '<div class="jrs-wt is-on is-open"><button type="button" class="jrs-wt__h" data-act="tg" data-g="' + w + '" aria-pressed="true"><i>✓</i><b>' + esc(wt(w)) + '</b><span class="jrs-link">Quitar</span></button>' +
        '<div class="jrs-lbl">De ' + esc(wt(w)) + ' saco</div>' +
        '<div class="jrs-step"><button type="button" data-st="n' + i + '" data-d="-1" aria-label="Menos">−</button>' +
        '<span><input class="jrs-in jrs-in--n" type="text" inputmode="numeric" data-in="n' + i + '" value="' + z.n + '"> <em data-s="nw' + i + '">' + esc(piece(m, z.n)) + '</em></span>' +
        '<button type="button" data-st="n' + i + '" data-d="1" aria-label="Más">+</button></div>' +
        '<div class="jrs-res" data-s="res' + i + '">Cada ' + esc(piece(m, 1)) + ' pesa <b>~' + esc(wt(g)) + '</b></div></div>';
    }).join('') + '</div>';
    h += '<div class="jrs-lbl">¿Partes de otro peso que no está? Escríbelo en gramos</div><div class="jrs-row">' + input('otherg', '', 'Ej: 450', 'num') + '<span>g</span><button type="button" class="jrs-btn jrs-btn--sm" data-act="addg">Añadir</button></div>';
    var got = sizes(m);
    h += got.length
      ? '<div class="jrs-ok" data-s="got">Te quedan ' + (got.length === 1 ? 'piezas' : 'estos tamaños') + ': <b>' + got.map(function (z) { return '~' + wt(z.g); }).map(esc).join(', ') + '</b>. Se guarda solo.</div>'
      : '<p class="jrs-warn" data-s="nosize">Todavía no has tocado ningún peso.</p>';
    return h;
  }, {
    act: function (a, el, m) {
      refsOf(m);
      var w, i;
      if (a === 'tg') {
        w = +el.getAttribute('data-g'); i = refIndex(m, w);
        if (i >= 0) { m.sizes.splice(i, 1); } else { m.sizes.push({ mode: 'ref', ref: w, n: 1, label: '' }); }
        return true;
      }
      if (a === 'addg') {
        var inp = root.querySelector('[data-in="otherg"]');
        w = Math.round(num(inp ? inp.value : '') / 5) * 5;
        if (w < 25 || w > 20000) { if (inp) { inp.focus(); } return false; }
        if (refIndex(m, w) < 0) { m.sizes.push({ mode: 'ref', ref: w, n: 1, label: '' }); }
        return true;
      }
    },
    step: function (n, d, m) { var z = m.sizes[+n.slice(1)]; if (z) { z.n = Math.max(1, Math.min(99, (z.n || 1) + d)); } return true; },
    input: function (n, v, m) {
      if (n === 'otherg') { return 'none'; }
      var i = +n.slice(1), z = m.sizes[i], k = Math.round(num(v));
      if (!z || k < 1) { return 'none'; }
      z.n = Math.min(99, k);
      var nw = S('nw' + i); if (nw) { nw.textContent = piece(m, z.n); }
      var r = S('res' + i); if (r) { r.innerHTML = 'Cada ' + esc(piece(m, 1)) + ' pesa <b>~' + esc(wt(sizeG(z))) + '</b>'; }
      var gt = S('got'); if (gt) { gt.innerHTML = 'Te quedan estos tamaños: <b>' + sizes(m).map(function (x) { return '~' + wt(x.g); }).map(esc).join(', ') + '</b>. Se guarda solo.'; }
    }
  });

  meatScreen('margin', function (m) {
    var z = sizes(m)[0] || { g: 250 };
    if (m.margin == null) { m.margin = 50; }
    return crumb(m) + q('Cuando cortas a ojo, ¿cuánto se te suele ir de más?', 'Por ejemplo, pides un ' + esc(m.singular || 'corte') + ' de ' + esc(wt(z.g)) + ' y te sale de ' + esc(wt(z.g + 50)) + '. Solo lo usamos para calcular lo que pesa el paquete del envío; el cliente paga el peso que se anuncia.') +
      chips('margin', [{ v: 0, l: 'Nada' }, { v: 25, l: '25 g' }, { v: 50, l: '50 g' }, { v: 75, l: '75 g' }, { v: 100, l: '100 g' }, { v: 150, l: '150 g' }], m.margin) +
      preview('<div class="jrs-card">Para el envío contamos cada ' + esc(m.singular || 'pieza') + ' de ~' + esc(wt(z.g)) + ' como ' + esc(wt(z.g + (+m.margin || 0))) + '.</div>');
  }, { chip: function (n, v, m) { m.margin = +v; return true; } });

  meatScreen('bone', function (m) {
    var h = crumb(m) + q('¿Lleva hueso?', '') + chips('bone', [{ v: 0, l: 'No' }, { v: 1, l: 'Sí' }], m.bone ? 1 : 0);
    if (m.bone) {
      if (!m.bonePct) { m.bonePct = 25; }
      h += '<div class="jrs-lbl">De un kilo, ¿cuánto es hueso más o menos?</div>' +
        chips('bonePct', [10, 15, 20, 25, 30, 35, 40].map(function (p) { return { v: p, l: p + ' %' }; }), m.bonePct);
      h += preview('<div class="jrs-card">De 1 kg quedan unos <b>' + esc(wt(1000 * yieldOf(m) / 100)) + '</b> de carne para comer. La calculadora lo tiene en cuenta.</div>');
    }
    return h;
  }, { chip: function (n, v, m) { if (n === 'bone') { m.bone = v === '1'; } else { m.bonePct = +v; } return true; } });

  meatScreen('person', function (m) {
    var zs = sizes(m);
    m.persons = m.persons || {};
    zs.forEach(function (z) { if (!num(m.persons[z.g])) { m.persons[z.g] = Math.max(0.5, Math.round(z.g * (yieldOf(m) / 100) / 250 * 2) / 2); } });
    return crumb(m) + q('¿Para cuántas personas da cada ' + esc(piece(m, 1)) + '?', 'En una comida normal. Lo que le dirías a un cliente en el mostrador. Si da para medio, pon 0,5.') +
      zs.map(function (z) {
        var n = num(m.persons[z.g]);
        return '<div class="jrs-size"><div class="jrs-size__h">1 ' + esc(piece(m, 1)) + ' de ~' + esc(wt(z.g)) + '</div><div class="jrs-lbl">da para</div>' +
          stepper('pp' + z.g, halves(n), n === 1 ? 'persona' : 'personas') + '</div>';
      }).join('') +
      (zs.length ? '' : '<p class="jrs-warn">Primero di de qué peso lo cortas.</p>');
  }, {
    step: function (n, d, m) {
      var g = +n.slice(2);
      m.persons[g] = Math.max(0.5, Math.min(30, (num(m.persons[g]) || 1) + d * 0.5));
      // Gramos de carne por adulto que salen de lo que ha dicho (para la calculadora)
      var zs = sizes(m), sum = 0;
      zs.forEach(function (z) { sum += z.g * (yieldOf(m) / 100) / persons(m, z.g); });
      if (zs.length) { m.gPerson = Math.round(sum / zs.length); }
      return true;
    }
  });

  meatScreen('price', function (m) {
    return crumb(m) + q('¿A cuánto vendes el kilo?', 'Con IVA, como en la pizarra. El precio de cada pieza sale solo: precio del kilo por lo que pesa.') +
      '<div class="jrs-row jrs-row--money">' + input('price', m.price, 'Ej: 39,90', 'num') + '<span>€ el kilo</span></div>' +
      preview(num(m.price) ? '<div class="jrs-tags">' + sizes(m).map(function (z) {
        return '<span class="jrs-tag">~' + esc(wt(z.g)) + ' · <b>' + esc(eur(priceOf(m, z.g))) + '</b></span>';
      }).join('') + '</div><p class="jrs-small">1 kg a ' + esc(eur(num(m.price))) + ' son ' + esc(eur(num(m.price))) + '; 2 kg, ' + esc(eur(2 * num(m.price))) + '.</p>' : '<p class="jrs-small">Pon el precio y verás lo que cuesta cada pieza.</p>');
  }, { input: function (n, v, m) { m.price = v; return 'soft'; } });

  meatScreen('vac', function (m) {
    if (m.vac == null) { m.vac = true; }
    return crumb(m) + q('¿Lo envasas al vacío pieza a pieza si te lo piden?', '') +
      chips('vac', [{ v: 1, l: 'Sí' }, { v: 0, l: 'No' }], m.vac ? 1 : 0) +
      preview('<div class="jrs-card">' + (m.vac ? 'El cliente podrá elegir "Al vacío, ' + (m.fem ? 'una a una' : 'uno a uno') + '" pagando el envasado.' : 'Solo se vende todo junto, en bandeja.') + '</div>');
  }, { chip: function (n, v, m) { m.vac = v === '1'; return true; } });

  meatScreen('tips', function (m) {
    m.more = m.more || [];
    return crumb(m) + q('¿Cómo le dices al cliente que lo haga?', 'Lo que le contarías en el mostrador. Si de alguna forma no se hace, déjalo en blanco.') +
      TIPKEYS.map(function (k, i) {
        return '<div class="jrs-lbl">' + esc(METHODS[i]) + '</div>' + area('tip_' + k, m.tips[k], i === 0 ? 'Ej: Sácalo una hora antes, brasa fuerte, 4 minutos por lado y sal gorda al final.' : '');
      }).join('') +
      m.more.map(function (x, i) {
        return '<div class="jrs-size"><div class="jrs-size__h">Otra forma <button type="button" class="jrs-link" data-act="rmway" data-i="' + i + '">Quitar</button></div>' +
          '<div class="jrs-lbl">¿Cuál?</div>' + input('wn' + i, x.n, 'Ej: Guisado, Rebozado, Al vino') +
          '<div class="jrs-lbl">¿Cómo se hace?</div>' + area('wt' + i, x.t, '') + '</div>';
      }).join('') +
      '<button type="button" class="jrs-btn jrs-btn--ghost jrs-btn--sm" data-act="addway">+ Sé otra forma de hacerlo</button>';
  }, {
    input: function (n, v, m) {
      if (n.indexOf('tip_') === 0) { m.tips[n.slice(4)] = v; return; }
      var x = m.more[+n.slice(2)];
      if (x) { x[n.charAt(1) === 'n' ? 'n' : 't'] = v; }
    },
    act: function (a, el, m) {
      if (a === 'addway') { m.more.push({ n: '', t: '' }); }
      if (a === 'rmway') { m.more.splice(+el.getAttribute('data-i'), 1); }
      return true;
    }
  });

  meatScreen('info', function (m) {
    return crumb(m) + q('¿Algo que deba saber el cliente?', 'Raza, de dónde viene, cuántos días de maduración, si es de pasto… Lo que le contarías para que se lo lleve.') +
      area('info', m.info, 'Ej: Vaca gallega, 30 días de maduración en cámara.') +
      '<div class="jrs-lbl">¿Y algo para nosotros? (no lo ve el cliente)</div>' + area('notes', m.notes, 'Ej: Los jueves no corto chuletón.');
  }, { input: function (n, v, m) { m[n] = v; } });

  meatScreen('packs', function (m) {
    var zs = sizes(m);
    var h = crumb(m) + q('¿Haces algún pack de ' + esc(lower(m.name)) + '?', 'Una oferta con precio cerrado, como "2 chuletones de 1 kg por 75 €". Si no haces, dale a Siguiente.');
    h += m.packs.map(function (pk, i) {
      if (!pk.g && zs[0]) { pk.g = zs[0].g; }
      var loose = (pk.pieces || 0) * priceOf(m, pk.g || 0);
      return '<div class="jrs-size"><div class="jrs-size__h">Pack ' + (i + 1) + ' <button type="button" class="jrs-link" data-act="rmpack" data-i="' + i + '">Quitar</button></div>' +
        '<div class="jrs-lbl">¿Cuántas piezas?</div>' + stepper('pp' + i, (pk.pieces || 2) + ' ' + piece(m, pk.pieces || 2)) +
        '<div class="jrs-lbl">¿De qué tamaño?</div>' + chips('pg' + i, zs.map(function (z) { return { v: z.g, l: '~' + wt(z.g) }; }), pk.g) +
        '<div class="jrs-lbl">Precio del pack</div><div class="jrs-row jrs-row--money">' + input('pr' + i, pk.price, 'Ej: 75', 'num') + '<span>€</span></div>' +
        (num(m.price) ? '<p class="jrs-small">Sueltas costarían ' + esc(eur(loose)) + (num(pk.price) && num(pk.price) < loose ? '. El cliente se ahorra ' + esc(eur(loose - num(pk.price))) + '.' : '.') + '</p>' : '') + '</div>';
    }).join('');
    h += '<button type="button" class="jrs-btn jrs-btn--ghost jrs-btn--sm" data-act="addpack">+ Añadir un pack</button>';
    return h;
  }, {
    step: function (n, d, m) { var pk = m.packs[+n.slice(2)]; pk.pieces = Math.max(1, Math.min(50, (pk.pieces || 2) + d)); return true; },
    chip: function (n, v, m) { m.packs[+n.slice(2)].g = +v; return true; },
    input: function (n, v, m) { var pk = m.packs[+n.slice(2)]; if (pk) { pk.price = v; } return 'soft'; },
    act: function (a, el, m) {
      if (a === 'addpack') { m.packs.push({ pieces: 2, g: (sizes(m)[0] || {}).g || 0, price: '' }); }
      if (a === 'rmpack') { m.packs.splice(+el.getAttribute('data-i'), 1); }
      return true;
    }
  });

  function editRow(label, value, step) {
    return '<div class="jrs-edit"><span><small>' + esc(label) + '</small>' + value + '</span><button type="button" class="jrs-btn jrs-btn--ghost jrs-btn--sm" data-act="edit" data-step="' + step + '">Cambiar</button></div>';
  }
  meatScreen('summary', function (m) {
    var zs = sizes(m), pr = num(m.price);
    var h = crumb(m) + q('Así lo verá el cliente', 'Si algo no cuadra, toca <b>Cambiar</b> al lado de lo que quieras arreglar.');
    if (zs.length) {
      h += '<div class="jrs-szs">' + zs.map(function (z) {
        return '<div class="jrs-szc"><b>~' + esc(wt(z.g)) + '</b><span>para ' + esc(personsText(persons(m, z.g))) + '</span><strong>' + (pr ? esc(eur(priceOf(m, z.g))) + ' / ' + esc(piece(m, 1)) : '¿precio?') + '</strong></div>';
      }).join('') + '</div>';
      var z = zs[Math.floor((zs.length - 1) / 2)];
      h += '<div class="jrs-recap">Si pide <b>2 ' + esc(piece(m, 2)) + ' de ~' + esc(wt(z.g)) + '</b> se lleva unos ' + esc(wt(2 * z.g)) + ' en total. Da para ' + esc(personsText(2 * persons(m, z.g))) + '.' +
        (pr ? ' Paga <b>' + esc(eur(2 * priceOf(m, z.g))) + '</b>.' : '') + '</div>';
    }
    if (!zs.length) { h += '<p class="jrs-warn">Falta decir de qué peso lo cortas.</p>'; }
    if (!pr) { h += '<p class="jrs-warn">Falta el precio por kilo.</p>'; }
    var tips = TIPKEYS.filter(function (k) { return String(m.tips[k] || '').trim(); }).length + (m.more || []).filter(function (x) { return String(x.n || '').trim(); }).length;
    h += '<div class="jrs-lbl">Lo que nos has contado</div><div class="jrs-edits">' +
      editRow('Carne', esc(m.name || '—'), 'name') +
      editRow('Cada pieza', 'un' + (m.fem ? 'a ' : ' ') + esc(piece(m, 1)) + ', dos ' + esc(piece(m, 2)), 'piece') +
      editRow('Pesos', zs.length ? zs.map(function (x) { return '~' + wt(x.g); }).map(esc).join(', ') : '<em>Sin marcar</em>', 'sizes') +
      editRow('Se te va de más al cortar', esc(wt(+m.margin || 0)), 'margin') +
      editRow('Hueso', m.bone ? 'Sí, un ' + esc(m.bonePct) + ' %' : 'No', 'bone') +
      editRow('Para cuántos da', zs.length ? zs.map(function (x) { return '~' + wt(x.g) + ': ' + halves(persons(m, x.g)); }).map(esc).join(' · ') : '<em>Sin pesos</em>', 'person') +
      editRow('Precio', pr ? esc(eur(pr)) + ' el kilo' : '<em>Falta</em>', 'price') +
      editRow('Al vacío', m.vac ? 'Sí' : 'No', 'vac') +
      editRow('Cómo se hace', tips ? tips + (tips === 1 ? ' forma' : ' formas') : '<em>Nada</em>', 'tips') +
      editRow('Lo que debe saber el cliente', m.info ? esc(String(m.info).slice(0, 60)) + (String(m.info).length > 60 ? '…' : '') : '<em>Nada</em>', 'info') +
      '</div>';
    return h;
  }, {
    act: function (a, el) {
      if (a !== 'edit') { return; }
      var p = parse(D.at);
      go('m' + p.meat + '-' + el.getAttribute('data-step'));
      D.ret = 'm' + p.meat + '-summary';
      render();
    }
  });

  /* --- Preguntas generales --- */
  var OCC_DEF = [{ name: 'Barbacoa', m: 1.2 }, { name: 'Comida normal', m: 1 }, { name: 'Cena ligera', m: 0.8 }, { name: 'Picoteo con más cosas', m: 0.6 }, { name: 'Sois de buen comer', m: 1.4 }];
  screens.occ = function () {
    if (!D.occ.length) { D.occ = OCC_DEF.map(function (o) { return { name: o.name, m: o.m }; }); }
    var opts = [{ v: 0.6, l: 'Mucho menos' }, { v: 0.8, l: 'Menos' }, { v: 1, l: 'Igual' }, { v: 1.2, l: 'Algo más' }, { v: 1.4, l: 'Mucho más' }, { v: 'off', l: 'No lo uso' }];
    return q('Comparado con una comida normal, ¿se come más o menos en…?', 'Así la calculadora ajusta la cantidad según el plan del cliente.') +
      D.occ.map(function (o, i) {
        return '<div class="jrs-lbl">' + esc(o.name) + '</div>' + chips('occ' + i, opts, o.off ? 'off' : o.m);
      }).join('') +
      '<div class="jrs-lbl">¿Otro plan que te pidan?</div><div class="jrs-row">' + input('newocc', '', 'Ej: Cocido de domingo') + '<button type="button" class="jrs-btn jrs-btn--sm" data-act="addocc">Añadir</button></div>';
  };
  handlers.occ = {
    chip: function (n, v) { var o = D.occ[+n.slice(3)]; if (v === 'off') { o.off = true; } else { o.off = false; o.m = +v; } return true; },
    act: function (a) {
      var el = root.querySelector('[data-in="newocc"]'), v = el ? el.value.trim() : '';
      if (a === 'addocc' && v) { D.occ.push({ name: cap(v), m: 1 }); return true; }
    },
    input: function () {}
  };

  screens.child = function () {
    if (!D.child) { D.child = 0.6; }
    return q('Un niño, ¿cuánto come comparado con un adulto?', '') +
      chips('child', [{ v: 0.5, l: 'La mitad' }, { v: 0.6, l: 'Algo más de la mitad' }, { v: 0.75, l: 'Tres cuartos' }, { v: 1, l: 'Como un adulto' }], D.child) +
      preview('<div class="jrs-card">2 adultos y 2 niños cuentan como ' + String(Math.round((2 + 2 * D.child) * 10) / 10).replace('.', ',') + ' personas.</div>');
  };
  handlers.child = { chip: function (n, v) { D.child = +v; return true; } };

  screens.faq = function () {
    if (!D.faq.length) { D.faq.push({ q: '', a: '', own: true }); }
    return q('¿Qué te preguntan más los clientes? ¿Qué les contestas?', 'Lo usa el ayudante de la tienda tal cual. Si una pregunta no la sabes o no te la hacen, déjala sin contestar.') +
      D.faq.map(function (f, i) {
        return '<div class="jrs-size">' + (f.own ? '<div class="jrs-lbl">Pregunta</div>' + input('fq' + i, f.q, 'Ej: ¿La carne llega fresca?') : '<div class="jrs-size__h">' + esc(f.q) + '</div>') +
          '<div class="jrs-lbl">Tu respuesta</div>' + area('fa' + i, f.a, '') + '</div>';
      }).join('') +
      '<button type="button" class="jrs-btn jrs-btn--ghost jrs-btn--sm" data-act="addfaq">+ Otra pregunta</button>';
  };
  handlers.faq = {
    input: function (n, v) { var f = D.faq[+n.slice(2)]; if (!f) { return; } if (n.charAt(1) === 'q') { f.q = v; } else { f.a = v; } },
    act: function (a) { if (a === 'addfaq') { D.faq.push({ q: '', a: '', own: true }); return true; } }
  };

  screens.shop = function () {
    var s = D.shop;
    if (!s.tolerance) { s.tolerance = 10; }
    return q('Unas últimas cosas', '') +
      '<div class="jrs-lbl">Una pieza cortada a mano, ¿cuánto puede variar de peso?</div>' +
      chips('tol', [5, 10, 15, 20].map(function (p) { return { v: p, l: '± ' + p + ' %' }; }), s.tolerance) +
      '<p class="jrs-small">El cliente verá "cada pieza pesa entre ' + esc(wt(1000 * (1 - s.tolerance / 100))) + ' y ' + esc(wt(1000 * (1 + s.tolerance / 100))) + '" en una de 1 kg.</p>' +
      '<div class="jrs-lbl">¿Cuánto cobras por envasar al vacío cada pieza?</div><div class="jrs-row jrs-row--money">' + input('vacPrice', s.vacPrice, 'Ej: 1,50', 'num') + '<span>€ por pieza</span></div>' +
      '<div class="jrs-lbl">Teléfono o WhatsApp para dudas</div>' + input('phones', s.phones, 'Ej: 600 000 000') +
      '<div class="jrs-lbl">¿Algún aviso sobre los envíos?</div>' + area('notice', s.notice, 'Ej: A Baleares solo enviamos de lunes a miércoles.');
  };
  handlers.shop = {
    chip: function (n, v) { D.shop.tolerance = +v; return true; },
    input: function (n, v) { D.shop[n] = v; }
  };

  screens.end = function () {
    var h = q(D.done ? '¡Muchas gracias!' : '¿Lo damos por terminado?', D.done ? 'Ya nos ha llegado todo. Si quieres cambiar algo, puedes volver con este enlace cuando quieras.' : 'Repasa la lista. Si falta alguna carne, dale a Atrás.');
    h += '<div class="jrs-sum">' + D.meats.map(function (m) {
      return '<div class="jrs-sum__r"><span>' + esc(m.name) + '<small>' + sizes(meat(D.meats.indexOf(m))).map(function (z) { return '~' + wt(z.g); }).join(' · ') + '</small></span><b>' + (m.done ? '✓' : 'Sin acabar') + '</b></div>';
    }).join('') + '</div>';
    if (!D.done) { h += '<button type="button" class="jrs-btn jrs-btn--big" data-act="finish">He terminado</button>'; }
    return h;
  };
  handlers.end = { act: function (a) { if (a === 'finish') { D.done = true; save(); return true; } } };

  /* ---------------- Pintar ---------------- */
  function current() {
    var p = parse(D.at);
    if (p.meat != null && !meat(p.meat)) { D.at = 'pick'; p = parse('pick'); }
    if (!screens[p.step]) { D.at = 'intro'; p = parse('intro'); }
    return p;
  }
  function progress() {
    var total = D.meats.length + 2, done = D.meats.filter(function (m) { return m.done; }).length;
    if (D.at === 'end' || D.done) { done = total; } else if (GEN_STEPS.indexOf(D.at) >= 0) { done = D.meats.length + 1; }
    S('bar').style.width = Math.round(done / total * 100) + '%';
  }
  function render() {
    var p = current(), m = p.meat != null ? meat(p.meat) : null;
    S('main').innerHTML = screens[p.step](m);
    var prev = prevOf(D.at);
    S('back').style.visibility = prev ? 'visible' : 'hidden';
    S('back').textContent = D.ret ? '← Volver' : '← Atrás';
    var nx = S('next');
    nx.textContent = D.ret ? 'Listo, ver cómo queda' : (D.at === 'pick' ? 'Ya están todas →' : (p.step === 'summary' ? 'Bien, elegir otra carne →' : (D.at === 'end' ? (D.done ? 'Volver al principio' : 'Repasar') : 'Siguiente →')));
    nx.style.display = ((D.at === 'end' && !D.done) || p.step === 'ask') ? 'none' : '';
    progress();
  }

  root.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target.closest('[data-chip],[data-st],[data-act],[data-meat]') : null;
    if (!t) { return; }
    var p = current(), m = p.meat != null ? meat(p.meat) : null, h = handlers[p.step] || {}, redraw = false;
    if (t.hasAttribute('data-meat') && h.meat) { h.meat(+t.getAttribute('data-meat')); return; }
    if (t.hasAttribute('data-chip') && h.chip) { redraw = h.chip(t.getAttribute('data-chip'), t.getAttribute('data-v'), m); }
    if (t.hasAttribute('data-st') && h.step) { redraw = h.step(t.getAttribute('data-st'), +t.getAttribute('data-d'), m); }
    if (t.hasAttribute('data-act') && h.act) { redraw = h.act(t.getAttribute('data-act'), t, m); }
    if (redraw) { touch(); keepFocus(render); }
  });
  root.addEventListener('input', function (e) {
    var t = e.target, n = t.getAttribute && t.getAttribute('data-in');
    if (!n) { return; }
    var p = current(), m = p.meat != null ? meat(p.meat) : null, h = handlers[p.step] || {};
    if (!h.input) { return; }
    var r = h.input(n, t.value, m);
    if (r !== 'none' && n !== 'newmeat' && n !== 'newocc') { touch(); }
    if (r === 'soft') { softPreview(); }
  });
  /** Actualiza la vista previa sin perder lo que se está escribiendo */
  function softPreview() {
    var p = current(), m = p.meat != null ? meat(p.meat) : null;
    var tmp = document.createElement('div'); tmp.innerHTML = screens[p.step](m);
    var a = S('main').querySelectorAll('.jrs-prev, .jrs-small'), b = tmp.querySelectorAll('.jrs-prev, .jrs-small');
    for (var i = 0; i < a.length && i < b.length; i++) { a[i].innerHTML = b[i].innerHTML; }
  }
  function keepFocus(fn) { var y = window.scrollY; fn(); window.scrollTo(0, y); }

  S('next').addEventListener('click', function () {
    var p = current();
    if (p.step === 'summary') { meat(p.meat).done = true; }
    if (D.at === 'end') { go(D.done ? 'pick' : 'end'); return; }
    if (D.at === 'm' + p.meat + '-name' && !(meat(p.meat).name || '').trim()) { var el = root.querySelector('[data-in="name"]'); if (el) { el.focus(); } return; }
    if (p.step === 'sizes' && !sizes(meat(p.meat)).length) { var w = S('nosize'); if (w) { w.textContent = 'Toca al menos un peso para seguir.'; w.scrollIntoView({ block: 'center' }); } return; }
    go(D.ret || nextOf(D.at));
  });
  S('back').addEventListener('click', function () { go(D.ret || prevOf(D.at)); });
  root.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.tagName === 'INPUT') {
      var n = e.target.getAttribute('data-in');
      if (n === 'newmeat') { handlers.pick.act('addmeat'); e.preventDefault(); }
      else if (n === 'otherg') { if (handlers.sizes.act('addg', null, meat(current().meat))) { touch(); render(); } e.preventDefault(); }
      else if (n === 'newocc') { if (handlers.occ.act('addocc')) { touch(); render(); } e.preventDefault(); }
    }
  });

  render();
})();
