// Effepi Master — poco JavaScript, senza librerie.
(function () {
  'use strict';

  // Numeri della home: crescono da zero quando entrano nello schermo.
  var counters = document.querySelectorAll('[data-count]');
  if (counters.length) {
    // Punto delle migliaia anche sui numeri di quattro cifre (2.000, non 2000).
    var fmt = { format: function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); } };
    var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var run = function (el) {
      var target = parseInt(el.dataset.count, 10) || 0;
      if (still) { el.textContent = fmt.format(target); return; }
      var start = null;
      var step = function (ts) {
        if (start === null) start = ts;
        var p = Math.min(1, (ts - start) / 1400);
        el.textContent = fmt.format(Math.round(target * (1 - Math.pow(1 - p, 3))));
        if (p < 1) requestAnimationFrame(step);
      };
      requestAnimationFrame(step);
    };
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { run(e.target); io.unobserve(e.target); } });
      }, { threshold: 0.4 });
      counters.forEach(function (el) { io.observe(el); });
    } else {
      counters.forEach(run);
    }
  }

  // Animazioni della home: partono quando il blocco entra nello schermo (una sola volta).
  var reveals = document.querySelectorAll('[data-reveal]');
  if (reveals.length) {
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (calm || !('IntersectionObserver' in window)) {
      reveals.forEach(function (el) { el.classList.add('is-in'); });
    } else {
      var seen = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('is-in'); seen.unobserve(e.target); } });
      }, { threshold: 0.25 });
      reveals.forEach(function (el) { seen.observe(el); });
    }
  }

  // Mappa dell'hero: le regioni si accendono a turno (con il mouse sopra, resta accesa quella indicata).
  var pins = document.querySelectorAll('[data-pin]');
  if (pins.length && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var cur = -1, hover = false;
    var show = function (n) { pins.forEach(function (p, i) { p.classList.toggle('is-on', i === n); }); };
    pins.forEach(function (p, i) {
      p.parentNode.addEventListener('mouseenter', function () { hover = true; });
      p.parentNode.addEventListener('mouseleave', function () { hover = false; });
      p.addEventListener('mouseenter', function () { cur = i; show(i); });
    });
    setInterval(function () { if (hover) return; cur = (cur + 1) % pins.length; show(cur); }, 1600);
  }

  // Scene animate della home: ogni scheda si può fermare e far ripartire.
  document.querySelectorAll('[data-scene-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var paused = b.closest('.en-scene').classList.toggle('is-paused');
      b.textContent = paused ? 'Riprendi' : 'Pausa';
      b.setAttribute('aria-label', (paused ? 'Riprendi' : 'Metti in pausa') + ' l\'animazione');
    });
  });

  // Menu a pulsante (mobile).
  var burger = document.querySelector('.ef-burger');
  var menu = document.getElementById('ef-menu');
  if (burger && menu) {
    var setMenu = function (open) {
      menu.classList.toggle('is-open', open);
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
      burger.setAttribute('aria-label', open ? 'Chiudi il menu' : 'Apri il menu');
    };
    // Fondo scuro dietro al menu laterale delle aree riservate (stile Control Room).
    var scrim = document.querySelector('[data-menu-close]');
    var setMenu = (function (base) {
      return function (open) { base(open); if (scrim) scrim.hidden = !open; };
    })(setMenu);
    burger.addEventListener('click', function () { setMenu(!menu.classList.contains('is-open')); });
    menu.addEventListener('click', function (e) { if (e.target.closest('a')) setMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menu.classList.contains('is-open')) { setMenu(false); burger.focus(); } });
    document.addEventListener('click', function (e) { if (!e.target.closest('.ef-header') && !e.target.closest('#ef-menu')) setMenu(false); });
  }

  // Moduli di registrazione: su schermi piccoli si vede un modulo alla volta (dealer o agente).
  var regs = document.querySelector('[data-regs]');
  if (regs) {
    var tabs = document.querySelectorAll('[data-regtab]');
    var activate = function (who) {
      regs.setAttribute('data-active', who);
      tabs.forEach(function (t) { t.setAttribute('aria-pressed', t.dataset.regtab === who ? 'true' : 'false'); });
    };
    tabs.forEach(function (t) { t.addEventListener('click', function () { activate(t.dataset.regtab); }); });
    var fromHash = function (h) {
      if (h === '#registrati-dealer') return 'dealer';
      if (h === '#registrati-agente') return 'agent';
      return null;
    };
    var go = function (h) {
      var who = fromHash(h);
      if (!who) return false;
      activate(who);
      var target = document.getElementById('registrati');
      if (target) target.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      return true;
    };
    document.addEventListener('click', function (e) {
      var a = e.target.closest('a[href^="#registrati-"]');
      if (a && go(a.getAttribute('href'))) e.preventDefault();
    });
    if (fromHash(location.hash)) { activate(fromHash(location.hash)); }
  }

  // Barra fissa "Registrati / Chiama" (mobile): compare dopo l'hero, sparisce sopra ai moduli.
  var bar = document.querySelector('[data-sticky-cta]');
  if (bar && 'IntersectionObserver' in window) {
    var hero = document.querySelector('.ef-hero-band');
    var form = document.getElementById('registrati');
    var past = false, onForm = false;
    var update = function () { bar.classList.toggle('is-on', past && !onForm); };
    if (hero) new IntersectionObserver(function (en) { past = !en[0].isIntersecting; update(); }).observe(hero);
    if (form) new IntersectionObserver(function (en) { onForm = en[0].isIntersecting; update(); }, { threshold: 0.15 }).observe(form);
  }

  // Conto alla rovescia delle Promo Dedicate.
  // L'orologio del visitatore può essere sbagliato: si parte dall'ora del server.
  var promos = document.querySelectorAll('[data-ends-at]');
  if (promos.length) {
    var holder = document.querySelector('[data-server-now]');
    var offset = holder ? new Date(holder.dataset.serverNow).getTime() - Date.now() : 0;
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var tick = function () {
      var now = Date.now() + offset;
      var alive = 0;
      promos.forEach(function (card) {
        if (!card.isConnected) return;
        var ms = new Date(card.dataset.endsAt).getTime() - now;
        if (ms <= 0) { card.remove(); return; } // scaduta: sparisce da sola
        alive++;
        var sec = Math.floor(ms / 1000);
        var clock = card.querySelector('[data-clock]');
        if (clock) clock.textContent = (sec >= 172800 ? Math.floor(sec / 86400) + 'g ' + pad(Math.floor((sec % 86400) / 3600)) : pad(Math.floor(sec / 3600))) + ':' + pad(Math.floor((sec % 3600) / 60)) + ':' + pad(sec % 60);
      });
      var empty = document.querySelector('[data-promo-empty]');
      if (empty) empty.hidden = alive > 0;
    };
    tick();
    setInterval(tick, 1000);
  }

  // Negozio ordini (21/12/2026): anteprima di prezzi e totale del carrello, pulsanti − e +.
  // Il totale valido lo ricalcola il server alla cassa e all'invio.
  var shop = document.querySelector('[data-shop]');
  if (shop) {
    var P = JSON.parse(shop.dataset.pricing);
    var euro = function (n) { return n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' €'; };
    var out = function (key, text) { var el = shop.querySelector('[data-out="' + key + '"]'); if (el) el.textContent = text; };
    var num = function (el) { return el ? parseFloat(String(el.value).replace(',', '.')) || 0 : 0; };
    var checked = function (name) { return shop.querySelector('[name="' + name + '"]:checked'); };
    var go = shop.querySelector('[data-cart-go]');
    var recalc = function () {
      var total = 0, ship = [], count = 0, unknown = false;
      var plafond = num(checked('plafond'));
      if (plafond > 0) {
        var pct = plafond <= P.plafond.threshold ? P.plafond.discount_low : P.plafond.discount_high;
        var cost = plafond - plafond * pct / 100;
        out('plafond', euro(cost) + ' (−' + String(pct).replace('.', ',') + '%)'); total += cost; count++;
      } else out('plafond', '');
      var sims = num(shop.querySelector('[name="sim_quantity"]'));
      if (sims > 0 && sims % P.sim_optima.multiple === 0 && sims <= P.sim_optima.max_quantity) {
        var unit = sims <= P.sim_optima.threshold ? P.sim_optima.price_low_qty : P.sim_optima.price_high_qty;
        out('sim', sims + ' × ' + euro(unit) + ' = ' + euro(sims * unit)); total += sims * unit; ship.push(P.sim_optima.shipping); count++;
      } else out('sim', sims > 0 ? 'solo multipli di ' + P.sim_optima.multiple : '');
      var anyPack = false;
      (P.sim_altri.operators || []).forEach(function (op) {
        var sel = checked('packages[' + op.id + ']'), pieces = sel ? parseInt(sel.value, 10) || 0 : 0, price = 0;
        // Scaglione: il più alto con "da" <= pezzi; il suo prezzo vale per tutte le SIM del pacchetto.
        if (op.quantities.indexOf(pieces) !== -1) op.tiers.forEach(function (t, k) { if (k === 0 || t.min <= pieces) price = t.price; });
        if (pieces && price) { anyPack = true; count++; total += pieces * price; out('package-' + op.id, pieces + ' × ' + euro(price) + ' = ' + euro(pieces * price)); }
        else out('package-' + op.id, '');
      });
      if (anyPack) ship.push(P.sim_altri.shipping);
      shop.querySelectorAll('[data-promo-price]').forEach(function (inp) {
        var q = Math.max(0, Math.floor(num(inp)));
        if (q) { count++; unknown = true; total += q * parseFloat(inp.dataset.promoPrice); }
      });
      shop.querySelectorAll('[data-row-qty]').forEach(function (inp) {
        var q = Math.max(0, Math.floor(num(inp))), price = num(shop.querySelector('[data-row-price="' + inp.dataset.rowQty + '"]'));
        if (q && price) { count++; unknown = true; total += q * price; }
      });
      var shipping = P.single_shipping ? Math.max.apply(null, [0].concat(ship)) : ship.reduce(function (a, b) { return a + b; }, 0);
      out('count', count ? (count === 1 ? '1 prodotto' : count + ' prodotti') : 'Carrello vuoto');
      out('total', euro(total + shipping));
      out('shipnote', !count ? 'Scegli i prodotti qui sopra' : (shipping ? 'trasporto ' + euro(shipping) + ' compreso' : '') + (unknown ? (shipping ? ' · ' : '') + 'altro trasporto a parte' : ''));
      if (go) go.disabled = !count;
    };
    shop.addEventListener('input', function (e) { if (e.target.matches('[data-calc]')) recalc(); });
    shop.addEventListener('change', function (e) { if (e.target.matches('[data-calc]')) recalc(); });
    recalc();
  }

  // Cassa: riepilogo e totale del modo di pagare scelto (con carta alcuni prezzi cambiano).
  var payViews = document.querySelectorAll('[data-pay-view]');
  if (payViews.length) {
    var showPay = function () {
      var on = document.querySelector('[name="payment_method"]:checked');
      if (on) payViews.forEach(function (el) { el.hidden = el.dataset.payView !== on.value; });
    };
    document.addEventListener('change', function (e) { if (e.target.name === 'payment_method') showPay(); });
    showPay();
  }

  // Campo quantità con − e +: passo e limiti dal campo stesso.
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-step]');
    if (!btn) return;
    var input = document.getElementById(btn.getAttribute('aria-controls'));
    if (!input) return;
    var step = parseInt(btn.dataset.step, 10) || 0, max = parseInt(input.max, 10) || Infinity, size = Math.abs(step) || 1;
    var now = parseInt(input.value, 10) || 0;
    // Da un valore "storto" (es. 30 SIM) si torna al multiplo più vicino nella direzione scelta.
    var next = step > 0 ? Math.floor(now / size) * size + size : Math.ceil(now / size) * size - size;
    input.value = Math.min(max, Math.max(0, next));
    input.dispatchEvent(new Event('input', { bubbles: true }));
  });

  // Select che cambia pagina da sola (scelta del dealer nel negozio).
  document.querySelectorAll('form[data-autosubmit] select').forEach(function (sel) {
    sel.addEventListener('change', function () { sel.form.submit(); });
  });

  // Copia (IBAN, causale): compare solo dove il browser sa copiare.
  if (navigator.clipboard && window.isSecureContext) {
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
      btn.hidden = false;
      btn.addEventListener('click', function () {
        navigator.clipboard.writeText(btn.dataset.copy).then(function () {
          var text = btn.textContent; btn.textContent = 'Copiato!';
          setTimeout(function () { btn.textContent = text; }, 1600);
        });
      });
    });
  }

  // Invio una volta sola: dopo il primo tocco i pulsanti si bloccano (anche quelli fuori dal form con form="...").
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.matches('form[data-once]')) return;
    setTimeout(function () {
      if (e.defaultPrevented) return;
      Array.prototype.forEach.call(form.elements, function (el) {
        if (el.type === 'submit') { el.disabled = true; el.dataset.label = el.textContent; el.textContent = 'Invio in corso…'; }
      });
    }, 0);
  });
  // Tornando indietro col browser la pagina può riaprirsi dalla cache con i pulsanti ancora bloccati.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-once]').forEach(function (form) {
      Array.prototype.forEach.call(form.elements, function (el) {
        if (el.type === 'submit' && el.dataset.label) { el.disabled = false; el.textContent = el.dataset.label; }
      });
    });
  });

  // Moduli con scelta del ruolo: compaiono solo i campi del ruolo scelto (dealer o agente).
  document.querySelectorAll('[data-role-form]').forEach(function (form) {
    var select = form.querySelector('[data-role-select]');
    if (!select) return;
    var apply = function () {
      form.querySelectorAll('[data-role-only]').forEach(function (box) {
        var on = box.getAttribute('data-role-only') === select.value;
        box.hidden = !on;
        box.querySelectorAll('input,select,textarea').forEach(function (f) { f.disabled = !on; });
      });
    };
    select.addEventListener('change', apply);
    apply();
  });

  // Calendario di prenotazione: giorni liberi del mese, poi gli orari del giorno scelto.
  var MONTHS = ['Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno', 'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre'];
  var WEEK = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var ymd = function (y, m, d) { return y + '-' + pad(m + 1) + '-' + pad(d); };
  var parseYmd = function (s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); };

  document.querySelectorAll('[data-cal]').forEach(function (cal) {
    var form = cal.closest('form');
    var region = form && form.querySelector('[name="region"]');
    var dateIn = cal.querySelector('[name="meeting_date"]');
    var timeIn = cal.querySelector('[name="meeting_time"]');
    var grid = cal.querySelector('[data-cal-grid]');
    var title = cal.querySelector('[data-cal-title]');
    var prev = cal.querySelector('[data-cal-prev]');
    var next = cal.querySelector('[data-cal-next]');
    var slotsBox = cal.querySelector('[data-cal-slots]');
    var hint = cal.querySelector('[data-booking-hint]');
    if (!form || !region || !dateIn || !timeIn || !grid) return;

    var now = new Date();
    var today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    var maxDate = parseYmd(cal.dataset.max);
    var view = new Date(today.getFullYear(), today.getMonth(), 1);
    var days = null; // giorni del mese visualizzato; null finché non arrivano
    var oldTime = timeIn.dataset.oldTime || '';
    var seq = 0;
    if (dateIn.value) { var d0 = parseYmd(dateIn.value); view = new Date(d0.getFullYear(), d0.getMonth(), 1); }

    var longDate = function (s) {
      return parseYmd(s).toLocaleDateString('it-IT', { weekday: 'long', day: 'numeric', month: 'long' });
    };

    var render = function () {
      title.textContent = MONTHS[view.getMonth()] + ' ' + view.getFullYear();
      prev.disabled = view.getTime() <= new Date(today.getFullYear(), today.getMonth(), 1).getTime();
      next.disabled = view.getTime() >= new Date(maxDate.getFullYear(), maxDate.getMonth(), 1).getTime();
      var html = WEEK.map(function (w) { return '<span class="ef-cal__dow">' + w + '</span>'; }).join('');
      var offset = (new Date(view.getFullYear(), view.getMonth(), 1).getDay() + 6) % 7;
      for (var i = 0; i < offset; i++) html += '<span></span>';
      var last = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate();
      for (var d = 1; d <= last; d++) {
        var key = ymd(view.getFullYear(), view.getMonth(), d);
        var free = days && region.value ? days[key] : undefined;
        var cls = 'ef-cal__day';
        var attrs = ' disabled';
        if (free > 0) { cls += ' is-free'; attrs = ''; }
        else if (free === 0) { cls += ' is-full'; }
        if (dateIn.value === key) cls += ' is-selected';
        html += '<button type="button" class="' + cls + '" data-day="' + key + '"' + attrs +
          (dateIn.value === key ? ' aria-pressed="true"' : '') + ' aria-label="' + longDate(key) +
          (free > 0 ? ', giorno con orari liberi' : free === 0 ? ', completo' : ', non disponibile') + '">' + d + '</button>';
      }
      grid.innerHTML = html;
    };

    var renderSlots = function (list) {
      slotsBox.innerHTML = '';
      list.forEach(function (s) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'ef-cal__slot'; b.textContent = s; b.dataset.time = s;
        b.setAttribute('aria-pressed', timeIn.value === s ? 'true' : 'false');
        if (timeIn.value === s) b.classList.add('is-selected');
        slotsBox.appendChild(b);
      });
    };

    var summary = function () {
      if (dateIn.value && timeIn.value) hint.textContent = 'Hai scelto ' + longDate(dateIn.value) + ' alle ' + timeIn.value + '.';
    };

    var loadSlots = function (key) {
      var mine = ++seq;
      slotsBox.innerHTML = '';
      hint.textContent = 'Cerco gli orari liberi…';
      fetch(cal.dataset.slotsUrl + '?data=' + encodeURIComponent(key) + '&regione=' + encodeURIComponent(region.value), { headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
        .then(function (res) {
          if (mine !== seq) return;
          if (!res.slots.length) {
            if (days) days[key] = 0;
            dateIn.value = ''; timeIn.value = '';
            render();
            hint.textContent = 'In questo giorno non ci sono più orari liberi: scegline un altro.';
            return;
          }
          if (oldTime && res.slots.indexOf(oldTime) === -1) { timeIn.value = ''; }
          renderSlots(res.slots);
          hint.textContent = timeIn.value ? '' : 'Scegli l\'orario per ' + longDate(key) + '.';
          summary();
        })
        .catch(function () { if (mine === seq) hint.textContent = 'Non riesco a caricare gli orari: riprova tra poco.'; });
    };

    var loadMonth = function () {
      var mine = ++seq;
      days = null;
      render();
      if (!region.value) { hint.textContent = 'Scegli prima la regione.'; return; }
      hint.textContent = 'Cerco i giorni liberi…';
      fetch(cal.dataset.daysUrl + '?mese=' + view.getFullYear() + '-' + pad(view.getMonth() + 1) + '&regione=' + encodeURIComponent(region.value), { headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
        .then(function (res) {
          if (mine !== seq) return;
          days = res.days || {};
          render();
          var any = Object.keys(days).some(function (k) { return days[k] > 0; });
          if (dateIn.value && days[dateIn.value] > 0) { loadSlots(dateIn.value); }
          else { hint.textContent = any ? 'Scegli un giorno evidenziato.' : 'In questo mese non ci sono giorni liberi: prova il mese successivo.'; }
        })
        .catch(function () { if (mine === seq) hint.textContent = 'Non riesco a caricare il calendario: riprova tra poco.'; });
    };

    grid.addEventListener('click', function (e) {
      var b = e.target.closest('[data-day]');
      if (!b || b.disabled) return;
      dateIn.value = b.dataset.day; timeIn.value = ''; oldTime = '';
      render();
      loadSlots(b.dataset.day);
    });
    slotsBox.addEventListener('click', function (e) {
      var b = e.target.closest('[data-time]');
      if (!b) return;
      timeIn.value = b.dataset.time; oldTime = '';
      slotsBox.querySelectorAll('[data-time]').forEach(function (x) {
        var on = x === b; x.classList.toggle('is-selected', on); x.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      summary();
    });
    prev.addEventListener('click', function () { view = new Date(view.getFullYear(), view.getMonth() - 1, 1); slotsBox.innerHTML = ''; loadMonth(); });
    next.addEventListener('click', function () { view = new Date(view.getFullYear(), view.getMonth() + 1, 1); slotsBox.innerHTML = ''; loadMonth(); });
    region.addEventListener('change', function () {
      dateIn.value = ''; timeIn.value = ''; oldTime = ''; slotsBox.innerHTML = '';
      loadMonth();
    });
    form.addEventListener('submit', function (e) {
      if (!dateIn.value || !timeIn.value) {
        e.preventDefault();
        hint.textContent = 'Scegli un giorno e un orario per la call.';
        cal.scrollIntoView({ block: 'center' });
      }
    });
    loadMonth();
  });
})();

// Occhio sui campi password: mostra o nasconde quello che si sta scrivendo.
(function () {
  'use strict';
  var eye = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var eyeOff = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.9 10.9 0 0 1 12 19C5 19 1 12 1 12a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.1 9.1 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>';
  document.querySelectorAll('input[type="password"]').forEach(function (input) {
    var wrap = document.createElement('div');
    wrap.className = 'ef-pw';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ef-pw__eye';
    btn.setAttribute('aria-label', 'Mostra la password');
    btn.setAttribute('aria-pressed', 'false');
    btn.innerHTML = eye;
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.innerHTML = show ? eyeOff : eye;
      btn.setAttribute('aria-label', show ? 'Nascondi la password' : 'Mostra la password');
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      input.focus();
    });
    wrap.appendChild(btn);
  });
})();

// Menu a settori dell'area riservata: ne resta aperto uno solo, si chiude cliccando fuori o con Esc.
(function () {
  'use strict';
  // Nel menu laterale (stile Control Room) i gruppi sono a fisarmonica: restano aperti finché non li chiudi.
  var menus = Array.prototype.filter.call(document.querySelectorAll('.ef-dd'), function (d) { return !d.closest('.cr-side'); });
  if (!menus.length) return;
  menus.forEach(function (d) {
    d.addEventListener('toggle', function () {
      if (d.open) menus.forEach(function (o) { if (o !== d) o.open = false; });
    });
  });
  document.addEventListener('click', function (e) {
    menus.forEach(function (d) { if (d.open && !d.contains(e.target)) d.open = false; });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') menus.forEach(function (d) { d.open = false; });
  });
})();

// Modifica in finestra (pagina Rete): il modulo sta in un <template> della riga e si apre in un'unica finestra condivisa.
(function () {
  'use strict';
  var dlg = document.getElementById('ef-edit-dialog');
  if (!dlg || typeof dlg.showModal !== 'function') return;
  var title = dlg.querySelector('.ef-dialog__title');
  var body = dlg.querySelector('.ef-dialog__body');
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-edit]');
    if (btn) {
      var tpl = document.getElementById(btn.getAttribute('data-edit'));
      if (!tpl) return;
      title.textContent = btn.getAttribute('data-title') || '';
      body.replaceChildren(tpl.content.cloneNode(true));
      dlg.showModal();
      return;
    }
    if (e.target === dlg) dlg.close(); // clic sullo sfondo scuro
  });
  dlg.addEventListener('close', function () { body.replaceChildren(); });
  // Dopo un errore di compilazione la finestra si riapre da sola con il modulo (data-open-on-load="id del template").
  var reopen = dlg.getAttribute('data-open-on-load');
  if (reopen) {
    var opener = document.querySelector('[data-edit="' + reopen + '"]');
    if (opener) opener.click();
  }
})();

// «Come funziona» accanto al titolo: apre la spiegazione della pagina (components/page-help).
(function () {
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-page-help]');
    if (btn && btn.nextElementSibling && btn.nextElementSibling.showModal) { btn.nextElementSibling.showModal(); return; }
    if (e.target.classList.contains('cr-helpbox')) e.target.close(); // clic sullo sfondo scuro
  });
})();

// Tabelle a schede su mobile: ogni cella riceve come etichetta il titolo della sua colonna (se non ce l'ha già).
(function () {
  document.querySelectorAll('table.ef-table--cards').forEach(function (table) {
    var heads = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
    table.querySelectorAll('tbody tr').forEach(function (tr) {
      var i = 0;
      Array.prototype.forEach.call(tr.children, function (td) {
        if (!td.hasAttribute('data-label') && heads[i]) td.setAttribute('data-label', heads[i]);
        if (!heads[i] && td.tagName === 'TD') td.classList.add('ef-td-actions');
        i += td.colSpan || 1;
      });
    });
  });
})();

// Conferma prima delle azioni che non si possono annullare: <form data-confirm="Testo della domanda">.
(function () {
  document.addEventListener('submit', function (e) {
    var form = e.target.closest('form[data-confirm]');
    var btn = e.submitter;
    var msg = (btn && btn.getAttribute('data-confirm')) || (form && form.getAttribute('data-confirm'));
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
})();

// Rete: cambiare l'agente Optima di un dealer sposta contratti e compensi Optima, quindi si chiede conferma.
(function () {
  document.addEventListener('submit', function (e) {
    var select = e.target.querySelector('select[data-optima-agent]');
    if (!select || e.defaultPrevented || (e.submitter && e.submitter.hasAttribute('formaction'))) return;
    var before = Array.prototype.find.call(select.options, function (o) { return o.defaultSelected; });
    var after = select.options[select.selectedIndex];
    if (!before || !before.value || before === after) return;
    var to = after.value ? 'da ' + before.text + ' a ' + after.text : 'e togliere ' + before.text;
    if (!window.confirm('Vuoi cambiare l\'agente OPTIMA di ' + select.getAttribute('data-optima-agent') + ' ' + to + '?\n\n'
      + 'Se devi cambiare solo Sharers o gli altri operatori, premi Annulla: lascia invariato l\'agente Optima e usa il menu "Agente Sharers e altri operatori".')) e.preventDefault();
  });
})();

// Materiali: "Condividi" usa la condivisione del telefono (WhatsApp, email...); sul computer copia il link.
(function () {
  var buttons = document.querySelectorAll('[data-share]');
  if (!buttons.length) return;
  var canShare = !!navigator.share;
  var canCopy = !!(navigator.clipboard && window.isSecureContext);
  if (!canShare && !canCopy) return;
  buttons.forEach(function (btn) {
    if (!canShare) btn.textContent = 'Copia link';
    btn.hidden = false;
    btn.addEventListener('click', function () {
      var url = btn.getAttribute('data-share');
      if (canShare) {
        navigator.share({ title: btn.getAttribute('data-share-title') || '', url: url }).catch(function () {});
        return;
      }
      navigator.clipboard.writeText(url).then(function () {
        var old = btn.textContent;
        btn.textContent = 'Link copiato';
        setTimeout(function () { btn.textContent = old; }, 1800);
      });
    });
  });
})();

// Rete › Dealer: spunte sulle righe per esportare solo i dealer scelti. La scelta resta cambiando pagina o filtri, finché la scheda del browser è aperta.
(function () {
  var bar = document.querySelector('[data-select-bar]');
  if (!bar) return;
  var key = 'ef-selezione-' + bar.getAttribute('data-select-bar');
  var rows = Array.prototype.slice.call(document.querySelectorAll('[data-select-row]'));
  var all = bar.querySelector('[data-select-all]');
  var picked = new Set();
  try { picked = new Set(JSON.parse(sessionStorage.getItem(key) || '[]')); } catch (e) { /* si riparte da zero */ }

  function draw() {
    var here = rows.filter(function (r) { r.checked = picked.has(r.value); return r.checked; }).length;
    var n = picked.size, away = n - here;
    all.checked = here > 0 && here === rows.length;
    all.indeterminate = here > 0 && here < rows.length;
    bar.querySelector('[data-select-count]').textContent = !n ? '' : (n === 1 ? '1 selezionato' : n + ' selezionati')
      + (away ? ' (' + away + ' fuori da questa pagina)' : '');
    bar.querySelector('[data-select-actions]').hidden = !n;
    // Con qualche spunta restano solo i pulsanti dei selezionati, così non ci si confonde.
    var exportAll = document.querySelector('[data-select-export]');
    if (exportAll) exportAll.hidden = n > 0;
    bar.elements.dealer_ids.value = Array.from(picked).join(',');
    try { sessionStorage.setItem(key, JSON.stringify(Array.from(picked))); } catch (e) { /* vale solo per questa pagina */ }
  }
  function set(row, on) { if (on) picked.add(row.value); else picked.delete(row.value); }

  rows.forEach(function (row) { row.addEventListener('change', function () { set(row, row.checked); draw(); }); });
  all.addEventListener('change', function () { var on = all.checked; rows.forEach(function (row) { set(row, on); }); draw(); });
  bar.querySelector('[data-select-clear]').addEventListener('click', function () { picked.clear(); draw(); all.focus(); });
  // Tornando indietro il browser può rimettere le spunte vecchie.
  window.addEventListener('pageshow', draw);
  bar.hidden = false;
  draw();
})();

// Materiali: anteprima della prima pagina dei PDF, disegnata dal browser con PDF.js (public/js/pdfjs).
// Nel back office l'immagine viene anche salvata sul server (data-pdf-save), così dealer e agenti la ricevono già pronta.
(function () {
  var boxes = document.querySelectorAll('[data-pdf-preview]');
  if (!boxes.length || !window.HTMLCanvasElement) return;
  var base = (document.querySelector('script[src*="js/app.js"]') || {}).src || '';
  base = base.replace(/js\/app\.js.*$/, 'js/pdfjs/');
  var loading = null;
  var worker = null;
  var loadLib = function () {
    if (loading) return loading;
    loading = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = base + 'pdf.min.js';
      s.onload = function () {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = base + 'pdf.worker.min.js';
        resolve(window.pdfjsLib);
      };
      s.onerror = reject;
      document.head.appendChild(s);
    });
    return loading;
  };
  // Una anteprima alla volta: sul telefono non si scaricano tanti PDF insieme.
  var queue = Promise.resolve();
  var render = function (box) {
    return loadLib().then(function (lib) {
      worker = worker || new lib.PDFWorker();
      return lib.getDocument({ url: box.getAttribute('data-pdf-preview'), worker: worker, disableAutoFetch: true, disableStream: true, standardFontDataUrl: base + 'standard_fonts/' }).promise;
    }).then(function (pdf) {
      return pdf.getPage(1).then(function (page) {
        var first = page.getViewport({ scale: 1 });
        var viewport = page.getViewport({ scale: Math.min(2, 640 / first.width) });
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(viewport.width);
        canvas.height = Math.round(viewport.height);
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        return page.render({ canvasContext: ctx, viewport: viewport }).promise.then(function () {
          pdf.cleanup();
          return canvas;
        });
      });
    }).then(function (canvas) {
      var img = document.createElement('img');
      img.alt = '';
      img.className = 'ef-mat__pdfimg';
      img.src = canvas.toDataURL('image/jpeg', 0.82);
      var label = box.querySelector('.ef-mat__format, :scope > span:not(.ef-mat__new)');
      if (label) label.remove();
      box.insertBefore(img, box.firstChild);
      box.classList.add('has-pdf-preview');
      var save = box.getAttribute('data-pdf-save');
      if (save && canvas.toBlob) {
        canvas.toBlob(function (blob) {
          if (!blob) return;
          var fd = new FormData();
          fd.append('_token', box.getAttribute('data-csrf') || '');
          fd.append('preview', blob, 'anteprima.jpg');
          fetch(save, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).catch(function () {});
        }, 'image/jpeg', 0.82);
      }
    }).catch(function () { /* PDF illeggibile o protetto: resta il riquadro "PDF". */ });
  };
  var start = function (box) { queue = queue.then(function () { return render(box); }); };
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (e.isIntersecting) { io.unobserve(e.target); start(e.target); }
      });
    }, { rootMargin: '300px' });
    boxes.forEach(function (b) { io.observe(b); });
  } else {
    boxes.forEach(start);
  }
})();

// Materiali (back office): spunte sulle righe e barra delle azioni sui selezionati.
(function () {
  var bar = document.querySelector('[data-mat-bulk]');
  if (!bar) return;
  var rows = Array.prototype.slice.call(document.querySelectorAll('[data-mat-row]'));
  var all = document.querySelector('[data-mat-all]');
  function draw() {
    var picked = rows.filter(function (r) { return r.checked; });
    var n = picked.length;
    bar.hidden = !n;
    bar.elements.ids.value = picked.map(function (r) { return r.value; }).join(',');
    bar.querySelector('[data-mat-count]').textContent = n === 1 ? '1 selezionato' : n + ' selezionati';
    if (all) { all.checked = n > 0 && n === rows.length; all.indeterminate = n > 0 && n < rows.length; }
    rows.forEach(function (r) { r.closest('tr').classList.toggle('is-picked', r.checked); });
  }
  rows.forEach(function (r) { r.addEventListener('change', draw); });
  if (all) all.addEventListener('change', function () { rows.forEach(function (r) { r.checked = all.checked; }); draw(); });
  bar.querySelector('[data-mat-clear]').addEventListener('click', function () { rows.forEach(function (r) { r.checked = false; }); draw(); });
  window.addEventListener('pageshow', draw);
  draw();
})();

// Materiali: vista a schede o a elenco, ricordata dal browser.
(function () {
  var sw = document.querySelector('[data-mat-view]');
  var list = document.querySelector('[data-mat-list]');
  if (!sw || !list) return;
  var key = 'ef-materiali-vista';
  function set(v) {
    list.classList.toggle('is-list', v === 'elenco');
    sw.querySelectorAll('[data-view]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-view') === v)); });
    try { localStorage.setItem(key, v); } catch (e) { /* solo per questa pagina */ }
  }
  var start = 'schede';
  try { start = localStorage.getItem(key) || 'schede'; } catch (e) { /* schede */ }
  sw.addEventListener('click', function (e) { var b = e.target.closest('[data-view]'); if (b) set(b.getAttribute('data-view')); });
  sw.hidden = false;
  set(start);
})();

// Filtro veloce sulle tabelle lunghe già caricate nella pagina (partials/quick-filter).
(function () {
  function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' '); }
  document.querySelectorAll('[data-quick-filter]').forEach(function (box) {
    var sel = box.getAttribute('data-quick-filter');
    var table = document.querySelector(sel);
    var input = box.querySelector('input');
    var count = box.querySelector('[data-qf-count]');
    var none = document.querySelector('[data-qf-none="' + sel + '"]');
    if (!table || !input) return;
    var rows = Array.prototype.slice.call(table.querySelectorAll(box.getAttribute('data-qf-rows') || 'tbody tr'));
    var total = rows.length;
    var label = count ? count.textContent.replace(/^\d+\s*/, '') : '';
    var texts = rows.map(function (r) { return norm(r.textContent); });
    var timer;
    function run() {
      var words = norm(input.value).trim().split(' ').filter(Boolean);
      var shown = 0;
      rows.forEach(function (r, i) {
        var ok = words.every(function (w) { return texts[i].indexOf(w) !== -1; });
        r.hidden = !ok;
        if (ok) shown++;
      });
      if (count) count.textContent = words.length ? shown + ' di ' + total + ' ' + label : total + ' ' + label;
      if (none) none.classList.toggle('is-on', shown === 0);
    }
    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 120); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  });
})();

// Destinatari delle promo (back office): criteri a comparsa, ricerca negli elenchi e conteggio di chi vedrà la promo.
(function () {
  var box = document.querySelector('[data-audience]');
  if (!box) return;
  var form = box.closest('form');
  var some = box.querySelector('[data-aud-some]');
  var out = box.querySelector('[data-aud-reach]');
  var norm = function (s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
  var timer, turn = 0;
  function reach() {
    var mine = ++turn;
    var data = new FormData();
    new FormData(form).forEach(function (v, k) { if (k === '_token' || k.indexOf('audience[') === 0) data.append(k, v); });
    fetch(box.dataset.url, { method: 'POST', body: data, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (r) {
        if (mine !== turn) return;
        var j = r.j;
        out.classList.toggle('is-warn', !r.ok || !(j.dealer + j.agent + j.capoarea));
        if (!r.ok) { out.textContent = j.message || 'Scelta non valida.'; return; }
        var chosen = form.querySelector('[data-aud-scope]:checked').value === 'some';
        out.textContent = !(j.dealer + j.agent + j.capoarea) ? 'Con queste scelte non la vede nessuno.'
          : 'La vedono: ' + j.text + (chosen && j.names.length ? '. Dealer: ' + j.names.join(', ') + (j.eligible > j.names.length ? ' e altri ' + (j.eligible - j.names.length) : '') : '') + '.';
      })
      .catch(function () { if (mine === turn) out.textContent = 'Conteggio non disponibile: la promo si salva lo stesso.'; });
  }
  box.addEventListener('change', function (e) {
    if (e.target.matches('[data-aud-scope]')) some.hidden = e.target.value !== 'some';
    var group = e.target.closest('[data-aud-group]');
    if (group) {
      var n = group.querySelectorAll('input[type=checkbox]:checked').length;
      var count = group.querySelector('[data-aud-count]');
      count.textContent = n;
      count.hidden = !n;
    }
    clearTimeout(timer);
    timer = setTimeout(reach, 250);
  });
  box.querySelectorAll('[data-aud-search]').forEach(function (input) {
    var rows = Array.prototype.slice.call(input.parentNode.querySelectorAll('.ef-aud__list label'));
    input.addEventListener('input', function () {
      var words = norm(input.value).split(/\s+/).filter(Boolean);
      rows.forEach(function (r) { var t = norm(r.textContent); r.hidden = !words.every(function (w) { return t.indexOf(w) !== -1; }); });
    });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  });
  reach();
})();
