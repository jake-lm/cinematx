// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA TEXAS — v7 behaviour
//  Vanilla. Unchanged PHP endpoints. theatre_1()'s sync algorithm carried over.
// ═══════════════════════════════════════════════════════════════════════════

(function () {
  'use strict';

  var $  = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  function post(url, data) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: new URLSearchParams(data).toString(),
      credentials: 'same-origin'
    }).then(function (r) { return r.json(); });
  }

  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; };
  var store = {
    get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  };

  // ══ The welcome ══════════════════════════════════════════════════════════
  // From the original site. Ten languages, ten-second cadence — originally a
  // ten-deep pyramid of nested jQuery callbacks.

  var GREETINGS = [
    'Welcome to the Cinema', 'Bienvenue au Cinéma', 'Добро пожаловать в кино',
    '劇場へようこそ', '쇼에 오신 걸 환영합니다', 'Bienvenido al Cine',
    'Willkommen im Kino', 'Καλώς ήλθατε στο κίνημα', 'Välkommen till Biografen',
    'सिनेमा में आपका स्वागत है'
  ];

  function initWelcome() {
    var el = $('#welcome');
    if (!el) return;

    // Rendered server-side too, so the greeting is already correct before this
    // runs and does not flash a nameless version first.
    var name = el.getAttribute('data-name') || '';
    var greet = function (s) { return name ? s + ', ' + name : s; };

    var i = 0;
    el.textContent = greet(GREETINGS[0]);
    setInterval(function () {
      el.classList.add('is-out');
      setTimeout(function () {
        i = (i + 1) % GREETINGS.length;
        el.textContent = greet(GREETINGS[i]);
        el.classList.remove('is-out');
      }, 500);
    }, 10000);
  }

  // ══ Image cycle ══════════════════════════════════════════════════════════
  // The Journal lead card and an article's own hero share this — both are a
  // box of stacked <img> (and, on the article page, <figcaption>) elements
  // with the current one carrying .is-on. Only ever rendered server-side when
  // there is a second image to fade to, so this never runs for a lone photo.

  function initImageCycle() {
    $$('.lead__art--cycle, .reading__figure--cycle').forEach(function (box) {
      var imgs = $$('img', box);
      if (imgs.length < 2) return;
      var caps = $$('figcaption', box);
      var i = 0;
      setInterval(function () {
        imgs[i].classList.remove('is-on');
        if (caps[i]) caps[i].classList.remove('is-on');
        i = (i + 1) % imgs.length;
        imgs[i].classList.add('is-on');
        if (caps[i]) caps[i].classList.add('is-on');
      }, 10000);
    });
  }

  // ══ Custom select ════════════════════════════════════════════════════════
  // Progressive enhancement over every real <select> on the site. The select
  // stays in the DOM — hidden, not removed, not display:none — so it is still
  // the thing that holds the value: form submission, FormData and any
  // existing $(...).val() all keep working untouched. Picking an option sets
  // select.value and fires a real 'change' event, so anything already
  // listening for that (autosave triggers, etc.) still runs exactly as
  // before. The open menu is one shared element appended to <body> and
  // positioned like the hovercard, rather than nested where the select lives —
  // nested would get clipped by the first scrolling ancestor (a sheet body, a
  // card), which a menu that can open near the bottom of one very much does.

  function initCustomSelect() {
    var selects = $$('select');
    if (!selects.length) return;

    var menu = document.createElement('ul');
    menu.className = 'xselect__menu';
    menu.setAttribute('role', 'listbox');
    document.body.appendChild(menu);

    var openEntry = null, opts = [], activeIndex = -1;

    function place(btn) {
      var r = btn.getBoundingClientRect();
      menu.style.width = r.width + 'px';
      var top = r.bottom + 4;
      // Flips upward only when there is genuinely more room there — a menu
      // that flips just because it is tall reads as broken, not smart.
      if (top + 260 > window.innerHeight - 8 && r.top > 260) top = r.top - 264;
      menu.style.left = Math.round(r.left + window.scrollX) + 'px';
      menu.style.top  = Math.round(top + window.scrollY) + 'px';
    }

    function closeMenu() {
      if (!openEntry) return;
      menu.classList.remove('is-on');
      openEntry.btn.setAttribute('aria-expanded', 'false');
      openEntry.wrap.classList.remove('is-open');
      openEntry = null;
      opts = [];
      activeIndex = -1;
    }

    function setActive(i) {
      if (opts[activeIndex]) opts[activeIndex].classList.remove('is-active');
      if (!opts.length) return;
      activeIndex = ((i % opts.length) + opts.length) % opts.length;
      opts[activeIndex].classList.add('is-active');
      opts[activeIndex].scrollIntoView({ block: 'nearest' });
    }

    function openMenu(entry) {
      if (entry.btn.disabled) return;
      if (openEntry === entry) { closeMenu(); return; }
      closeMenu();
      openEntry = entry;

      menu.innerHTML = '';
      opts = $$('option', entry.select).map(function (o) {
        var on = o.value === entry.select.value;
        var li = document.createElement('li');
        li.className = 'xselect__opt' + (on ? ' is-on' : '');
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', on ? 'true' : 'false');
        li.textContent = o.textContent;
        li.dataset.value = o.value;
        menu.appendChild(li);
        return li;
      });

      place(entry.btn);
      menu.classList.add('is-on');
      entry.btn.setAttribute('aria-expanded', 'true');
      entry.wrap.classList.add('is-open');
      var idx = opts.findIndex(function (li) { return li.dataset.value === entry.select.value; });
      setActive(idx >= 0 ? idx : 0);
    }

    function choose(i) {
      if (!openEntry) return;
      var entry = openEntry, li = opts[i];
      if (!li) return;
      entry.select.value = li.dataset.value;
      entry.select.dispatchEvent(new Event('change', { bubbles: true }));
      closeMenu();
      entry.btn.focus();
    }

    function syncLabel(entry) {
      var current = entry.select.options[entry.select.selectedIndex];
      entry.label.textContent = current ? current.textContent : '';
    }

    selects.forEach(function (select) {
      if (select.dataset.xselect) return;
      select.dataset.xselect = '1';

      var wrap = document.createElement('div');
      wrap.className = 'xselect';
      select.parentNode.insertBefore(wrap, select);

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'xselect__btn';
      btn.setAttribute('aria-haspopup', 'listbox');
      btn.setAttribute('aria-expanded', 'false');
      btn.disabled = select.disabled;

      var label = document.createElement('span');
      label.className = 'xselect__label';
      btn.appendChild(label);

      var caret = document.createElement('i');
      caret.className = 'fa-solid fa-chevron-down xselect__caret';
      btn.appendChild(caret);

      // Programmatically reachable still (a validation failure can focus it),
      // just no longer a stop on the way there — the button is that now.
      select.tabIndex = -1;
      select.setAttribute('aria-hidden', 'true');

      wrap.appendChild(select);
      wrap.appendChild(btn);

      var entry = { select: select, wrap: wrap, btn: btn, label: label };
      syncLabel(entry);

      // The one thing this never has to special-case: whatever else changes
      // the select's value — us, or a script setting .val() and triggering
      // change — this is the single place the label redraws from.
      select.addEventListener('change', function () { syncLabel(entry); });

      btn.addEventListener('click', function () {
        if (openEntry === entry) closeMenu(); else openMenu(entry);
      });

      btn.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          if (openEntry !== entry) { openMenu(entry); return; }
          setActive(activeIndex + (e.key === 'ArrowDown' ? 1 : -1));
        } else if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          if (openEntry === entry) choose(activeIndex); else openMenu(entry);
        } else if (e.key === 'Escape' && openEntry === entry) {
          closeMenu();
        }
      });
    });

    menu.addEventListener('click', function (e) {
      var li = e.target.closest ? e.target.closest('.xselect__opt') : null;
      if (li) choose(opts.indexOf(li));
    });

    // Mouse and keyboard share one highlight rather than two competing
    // states — hovering an option moves the same .is-active setActive()
    // already draws for the arrow keys, so whichever you used last is
    // consistently what Enter would pick.
    menu.addEventListener('mouseover', function (e) {
      var li = e.target.closest ? e.target.closest('.xselect__opt') : null;
      if (li) setActive(opts.indexOf(li));
    });

    // Mirrors the hovercard: closing on scroll rather than repositioning is
    // the simpler correct behaviour, and outside clicks close it same as any
    // other open panel on the page. Scrolling the menu's own option list is
    // not "scroll" in that sense, though — a long list (every film, in the
    // admin panel) is exactly why it scrolls internally in the first place.
    document.addEventListener('click', function (e) {
      if (!openEntry) return;
      if (e.target.closest && (e.target.closest('.xselect__menu') || e.target.closest('.xselect'))) return;
      closeMenu();
    });
    window.addEventListener('scroll', function (e) {
      if (openEntry && menu.contains(e.target)) return;
      closeMenu();
    }, true);
    window.addEventListener('resize', closeMenu);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && openEntry) closeMenu(); });
  }

  // ══ Theme ════════════════════════════════════════════════════════════════
  // Dark is the default, set on <html> by _head.php; a stored choice wins, and
  // prefers-color-scheme is never consulted.

  function initTheme() {
    var btn = $('#theme');
    if (!btn) return;
    // Marquee's dark variant counts too — a stored Marquee family loads as
    // 'marquee-dark', and this button should read that as dark, not light.
    function isDark() { return /dark$/.test(document.documentElement.getAttribute('data-theme') || ''); }
    function paint() {
      btn.innerHTML = '<i class="fa-solid fa-' + (isDark() ? 'sun' : 'moon') + '"></i>';
      btn.title = isDark() ? 'Light' : 'Dark';
      $$('[data-theme-flip] span').forEach(function (s) { s.textContent = isDark() ? 'Light mode' : 'Dark mode'; });
      var top = $('meta[name=theme-color]');               // the phone's own bar, above the page
      if (top) top.content = isDark() ? '#0E0E10' : '#F4F1EB';
    }
    paint();
    btn.addEventListener('click', function () {
      var next = isDark() ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      // The load-time script in _head.php reads the per-family mode key first
      // and only falls back to 'ctx-theme', so a stale value there — left by
      // the parked theme switcher — outvoted this button on every reload and
      // snapped the page back to dark. This button is the paper theme's
      // light/dark toggle, so it writes exactly what that script reads.
      store.set('ctx-theme-family', 'paper');
      store.set('ctx-theme-mode-paper', next);
      store.set('ctx-theme', next);
      paint();
    });
    $$('[data-theme-flip]').forEach(function (b) { b.addEventListener('click', function () { btn.click(); }); });
  }

  // ══ Theme switcher ═══════════════════════════════════════════════════════
  // Public-site-only replacement for the plain sun/moon button above — the
  // admin panel keeps #theme and initTheme() completely unchanged, since a
  // page only ever renders one of #theme or #theme-trigger and each init
  // no-ops when its markup is absent. Adds a family (Paper/Marquee) on top
  // of light/dark: a swatch pair mirrors the picker already built for the
  // Instagram admin page, and the mode button applies to whichever family
  // is active. Each family remembers its own last mode (ctx-theme-mode-<fam>)
  // rather than one shared flag — that's what makes Marquee "default dark,
  // still toggle to light" work with no special case: the first time
  // there's simply no stored mode for it yet.
  function initThemeSwitcher() {
    var trigger = $('#theme-trigger'), menu = $('#theme-menu');
    if (!trigger || !menu) return;

    // Escapes the bar's own stacking context, same reason the You menu and
    // the custom-select menu both live at the body level.
    document.body.appendChild(menu);

    var modeBtn  = $('.theme-mode', menu);
    var swatches = $$('.theme-swatch', menu);

    function family() { return store.get('ctx-theme-family') || 'paper'; }
    function mode(fam) {
      // The legacy fallback matches the same one-time bridge in _head.php's
      // inline FOUC script, so a returning dark-mode visitor's preference
      // survives the switch to per-family storage instead of silently
      // resetting to the default the first time this runs.
      var stored = store.get('ctx-theme-mode-' + fam) || (fam === 'paper' ? store.get('ctx-theme') : null);
      return stored || 'dark';
    }

    function paint() {
      var fam = family(), m = mode(fam), dark = m === 'dark';
      var theme = fam === 'marquee' ? (dark ? 'marquee-dark' : 'marquee') : (dark ? 'dark' : 'light');
      document.documentElement.setAttribute('data-theme', theme);

      swatches.forEach(function (s) { s.classList.toggle('is-on', s.getAttribute('data-family') === fam); });
      modeBtn.innerHTML = '<i class="fa-solid fa-' + (dark ? 'sun' : 'moon') + '"></i><span>' + (dark ? 'Light' : 'Dark') + '</span>';
      trigger.innerHTML = '<i class="fa-solid fa-' + (dark ? 'moon' : 'sun') + '"></i>';
      trigger.title = fam.charAt(0).toUpperCase() + fam.slice(1) + ', ' + m;
    }
    paint();

    swatches.forEach(function (s) {
      s.addEventListener('click', function () {
        store.set('ctx-theme-family', s.getAttribute('data-family'));
        paint();
      });
    });
    modeBtn.addEventListener('click', function () {
      var fam = family();
      store.set('ctx-theme-mode-' + fam, mode(fam) === 'dark' ? 'light' : 'dark');
      paint();
    });

    function place() {
      var r = trigger.getBoundingClientRect();
      var w = menu.offsetWidth;
      var left = Math.min(Math.max(8, r.right - w), window.innerWidth - w - 8);
      menu.style.left = Math.round(left) + 'px';
      menu.style.top  = Math.round(r.bottom + 8) + 'px';
    }
    function open()  { menu.classList.add('is-on'); place(); trigger.setAttribute('aria-expanded', 'true'); }
    function close() { menu.classList.remove('is-on'); trigger.setAttribute('aria-expanded', 'false'); }

    trigger.addEventListener('click', function (e) {
      e.stopPropagation();
      if (menu.classList.contains('is-on')) close(); else open();
    });
    // Mirrors the You menu: closing on scroll rather than repositioning,
    // and any click outside either the trigger or the open menu closes it.
    document.addEventListener('click', function (e) {
      if (!menu.classList.contains('is-on')) return;
      if (e.target.closest && (e.target.closest('.theme-menu') || e.target === trigger || trigger.contains(e.target))) return;
      close();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);
  }

  // ══ Film Forecast card ═══════════════════════════════════════════════════
  // The front page's play button. src is only ever set on first play — the
  // <audio> tag itself stays preload="none" so the front page never pulls an
  // mp3 just for having the card on screen, the same reasoning startSync()
  // already gives for the theatre video's own preload.
  function initForecastCard() {
    var btn = $('#forecast-play'), audio = $('#forecast-audio'), elapsed = $('#forecast-elapsed');
    if (!btn || !audio) return;
    var icon = $('i', btn);

    function fmt(s) {
      s = Math.max(0, Math.floor(s || 0));
      var m = Math.floor(s / 60), sec = s % 60;
      return m + ':' + (sec < 10 ? '0' : '') + sec;
    }

    btn.addEventListener('click', function () {
      if (!audio.src) audio.src = btn.getAttribute('data-src');
      // play() returns a promise that rejects on a genuine playback failure
      // (a network blip, an unsupported source) — caught so that shows up
      // as a quietly-reset icon, not an uncaught-rejection console error.
      if (audio.paused) audio.play().catch(function () { icon.className = 'fa-solid fa-play'; });
      else audio.pause();
    });
    audio.addEventListener('play', function () {
      icon.className = 'fa-solid fa-pause';
      // Slides open on first play, same class the whole rest of a listen —
      // pausing partway through leaves the elapsed time showing where
      // playback stopped rather than collapsing it shut again.
      if (elapsed) elapsed.classList.add('is-on');
    });
    audio.addEventListener('pause', function () { icon.className = 'fa-solid fa-play'; });
    audio.addEventListener('timeupdate', function () {
      if (elapsed) elapsed.textContent = fmt(audio.currentTime) + ' / ';
    });
    audio.addEventListener('ended', function () {
      icon.className = 'fa-solid fa-play';
      if (elapsed) elapsed.textContent = '0:00 / ';
    });
  }

  // ══ Stack options ════════════════════════════════════════════════════════
  // Whether Alamo/Fathom's chain screenings collapse into one card
  // (ctx_fold_venue() in v7/screenings.php) is decided server-side at render
  // time, not a show/hide toggle like every other client-side preference
  // here — so unlike those, this one has to survive as a real cookie PHP can
  // read, not just localStorage. Same popover shape as initThemeSwitcher()
  // otherwise (open/close/place/outside-click/Escape), just one checkbox
  // instead of swatches, and a page reload instead of an instant repaint —
  // there's no client-side way to un-collapse a card PHP already merged into
  // one entry.
  function initStackMenu() {
    var trigger = $('#stack-trigger'), menu = $('#stack-menu');
    if (!trigger || !menu) return;

    document.body.appendChild(menu);
    var checkbox = $('#stack-toggle', menu);

    function place() {
      var r = trigger.getBoundingClientRect();
      var w = menu.offsetWidth;
      var left = Math.min(Math.max(8, r.right - w), window.innerWidth - w - 8);
      menu.style.left = Math.round(left) + 'px';
      menu.style.top  = Math.round(r.bottom + 8) + 'px';
    }
    function open()  { menu.classList.add('is-on'); place(); trigger.setAttribute('aria-expanded', 'true'); }
    function close() { menu.classList.remove('is-on'); trigger.setAttribute('aria-expanded', 'false'); }

    trigger.addEventListener('click', function (e) {
      e.stopPropagation();
      if (menu.classList.contains('is-on')) close(); else open();
    });
    document.addEventListener('click', function (e) {
      if (!menu.classList.contains('is-on')) return;
      if (e.target.closest && (e.target.closest('.stack-menu') || e.target === trigger || trigger.contains(e.target))) return;
      close();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);

    checkbox.addEventListener('change', function () {
      var maxAge = 60 * 60 * 24 * 365; // a year — same "remember it" lifetime as any other saved preference here
      document.cookie = 'ctx_stack=' + (checkbox.checked ? '1' : '0') + '; path=/; max-age=' + maxAge;
      location.reload();
    });
  }

  // ══ Rail ═════════════════════════════════════════════════════════════════

  function initRail() {
    var app = $('#app'), btn = $('#rail-toggle');
    if (!app || !btn) return;
    // The starting state is settled in _head.php, before first paint.
    function label() {
      var shut = app.classList.contains('is-collapsed');
      btn.title = shut ? 'Open menu' : 'Collapse menu';
      btn.setAttribute('aria-expanded', String(!shut));
    }
    label();
    btn.addEventListener('click', function () {
      store.set('ctx-rail', app.classList.toggle('is-collapsed') ? 'collapsed' : 'open');
      label();
    });
  }

  // ══ Where you are ════════════════════════════════════════════════════════
  // On the front page the links are places on it. The last one whose top has
  // passed a third of the way up the window is lit; at the very end, the last.

  function initSpy() {
    var links = $$('[data-spy]'), was = null, more = $('[data-more]');
    var spots = links.map(function (a) { return document.getElementById(a.getAttribute('data-spy')); })
      .filter(function (el, i, all) { return el && all.indexOf(el) === i; });
    // A section with nothing in it isn't on the page (On Film, some weeks), so neither is its link.
    if (spots.length) links.forEach(function (a) { if (!document.getElementById(a.getAttribute('data-spy'))) a.style.display = 'none'; });
    window.addEventListener('load', function () {
      setTimeout(function () { document.documentElement.classList.add('glides'); if (spots.length) look(); }, 300);   // see html.glides
    });
    if (!spots.length) return;
    function look() {
      var line = window.innerHeight / 3, now = '', best = -Infinity, foot = null, low = -Infinity;
      spots.forEach(function (el) {
        var top = el.getBoundingClientRect().top, id = el.id;
        if (top <= line && top >= best) { best = top; now = id; }
        if (top >= low) { low = top; foot = id; }
      });
      if (window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) now = foot;
      if (now === was) return;
      was = now;
      links.forEach(function (a) {
        var on = a.getAttribute('data-spy') === now;
        a.classList.toggle('is-on', on);
        if (on) a.setAttribute('aria-current', 'location'); else a.removeAttribute('aria-current');
        var row = a.parentNode;      // where the links don't all fit, keep the lit one in sight
        if (on && row.scrollWidth > row.clientWidth) row.scrollTo({ left: a.offsetLeft - row.offsetLeft - (row.clientWidth - a.offsetWidth) / 2, behavior: 'smooth' });
      });
      if (more) more.classList.toggle('is-on', !!now && !$('.is-on[data-spy]', more.parentNode));      // a place that's in the menu
    }
    window.addEventListener('scroll', look, { passive: true });
    window.addEventListener('resize', look);
    look();
  }

  // ══ The "You" menu ═══════════════════════════════════════════════════════
  // A member's own pages: from their name in the bar, or on phones from the
  // strip along the foot. A small menu, not a sheet: four links don't need a
  // scrim and a page-covering panel.

  function initYouMenu() {
    var btns = $$('[data-you]'), menu = $('#you-menu'), btn = null;
    if (!btns.length || !menu) return;

    // Escapes the strip's own overflow (it scrolls horizontally on phones),
    // the same reason the custom-select menu and the hovercard
    // both live at the body level rather than nested where they open.
    document.body.appendChild(menu);

    function place() {
      var r = btn.getBoundingClientRect();
      var w = menu.offsetWidth;
      var left = r.left + r.width / 2 - w / 2;
      left = Math.min(Math.max(8, left), window.innerWidth - w - 8);
      menu.style.left = Math.round(left) + 'px';
      var under = r.bottom < window.innerHeight / 2;      // the bar's opens down, the strip's up
      menu.style.top  = Math.round(under ? r.bottom + 8 : r.top - menu.offsetHeight - 8) + 'px';
    }

    function open(from) {
      btn = from;
      menu.classList.add('is-on');
      place();
      btn.setAttribute('aria-expanded', 'true');
    }
    function close() {
      menu.classList.remove('is-on');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    btns.forEach(function (b) {
      b.addEventListener('click', function (e) {
        e.stopPropagation();
        if (menu.classList.contains('is-on')) close(); else open(b);
      });
    });
    document.addEventListener('click', function (e) {
      if (menu.classList.contains('is-on') && (!menu.contains(e.target) || e.target.closest('a'))) close();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);
  }

  // ══ The List — view mode + venue filter ══════════════════════════════════
  // Every screening for the day is in the DOM. The panel scrolls internally,
  // so nothing is hidden behind a required navigation and the page still
  // never scrolls. Filtering hides rather than re-fetches.

  // Drives both the front page and /list/. The front page has no .day
  // wrappers and no time filter; the list page has both. Same code either way.
  //
  //   [data-view]    grid | rows                    — persisted
  //   [data-narrow]  all | venue:<slug> | source:user
  //   [data-when]    week | today | tmrw            — list page only
  //   [data-by]      time | film                    — persisted. The front page only
  //                  has a film button there; picking a data-view goes back to time
  //
  // Each screening is rendered once per view, so counts only tally .shot —
  // and by data-count rather than by element, because a folded venue card
  // stands for all of its showings.

  function initList() {
    // Gate on the toggle, not on the views. The profile page reuses .rows-view
    // for its writing list with is-on set server-side; without this guard
    // applyView() stripped that class and silently emptied the section.
    if (!$$('[data-view]').length) return;

    var listing  = $('#listing');
    var todayKey = listing && listing.getAttribute('data-today');
    var tmrwKey  = listing && listing.getAttribute('data-tmrw');

    var state = {
      view: store.get('ctx-view') === 'rows' ? 'rows' : 'grid',
      narrow: 'all',
      when:   'week',
      by:     'time'
    };

    // By film: a box for every film and a strip of its dates (ctx_film_box()).
    // Narrowing hides dates, then any film left with none, and re-sorts so the
    // order still follows the next showing you can see. The front page fetches
    // the boxes when they're first wanted (data-src) and shows them data-step
    // at a time; /list/ has them all from the start.
    var films = $('#films');
    var asked = new URLSearchParams(window.location.search).get('by');
    if (films && (asked || store.get('ctx-by')) === 'film') state.by = 'film';
    var step  = films ? parseInt(films.getAttribute('data-step'), 10) || Infinity : 0;
    var limit = step;
    var grid  = films && $('.films__grid', films);
    var next  = films && $('.films__next', films);
    var src   = films && films.getAttribute('data-src');

    function loadFilms() {
      if (!src) return;
      var from = src;
      src = null;
      grid.innerHTML = '<p class="films__say" role="status">Loading films…</p>';
      fetch(from, { credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
        .then(function (html) { grid.innerHTML = html; apply(); })
        .catch(function () {
          src = from;      // so opening the view again tries again
          grid.innerHTML = '<p class="films__say" role="status">Couldn’t load the films. Try again in a moment.</p>';
        });
    }

    function applyFilms(inScope) {
      var out = { shown: 0, all: 0, venues: {} };
      var cards = $$('.film', grid).map(function (card) {
        var here = {}, first = null, open = [], printed = false;
        $$('.film__day', card).forEach(function (day) {
          var key = day.getAttribute('data-day'), scoped = inScope(key), any = false;
          $$('.film__line', day).forEach(function (line) {
            var ok = scoped && matches(line);
            if (scoped) here[line.getAttribute('data-venue')] = true;
            if (scoped && line.hasAttribute('data-print')) printed = true;
            line.classList.toggle('is-hidden', !ok);
            if (ok) { first = first || line; any = true; }
          });
          day.classList.toggle('is-hidden', !any);
          if (any) open.push(key);
        });
        showDay(card, open);
        Object.keys(here).forEach(function (v) { out.venues[v] = (out.venues[v] || 0) + 1; });
        if (Object.keys(here).length) out.all++;
        if (printed) prints++;
        if (first) out.shown++;
        return { el: card, t: first ? +first.getAttribute('data-t') : Infinity };
      });
      cards.sort(function (a, b) { return a.t - b.t; }).forEach(function (c, i) {
        c.el.classList.toggle('is-hidden', c.t === Infinity || i >= limit);
        grid.appendChild(c.el);
      });
      if (next) next.hidden = out.shown <= limit;
      fold();
      return out;
    }

    // The date that was picked, or the first one left if it's been narrowed away.
    function showDay(card, open) {
      var day = card.getAttribute('data-picked');
      if (open.indexOf(day) < 0) day = open[0];
      card.classList.toggle('is-one', open.length === 1);
      $$('.film__date', card).forEach(function (b) {
        var key = b.getAttribute('data-day');
        b.classList.toggle('is-hidden', open.indexOf(key) < 0);
        b.classList.toggle('is-on', key === day); b.setAttribute('aria-pressed', key === day);
      });
      $$('.film__day', card).forEach(function (d) { d.classList.toggle('is-on', d.getAttribute('data-day') === day); });
    }

    // A description's first few lines (--lines), then "more". Heights are all measured
    // before any is set, so a hundred boxes cost one layout.
    function fold() {
      if (state.by !== 'film') return;
      $$('.film:not(.is-hidden) .film__text', grid).map(function (text) {
        var css = getComputedStyle(text);
        return { text: text, read: text.nextElementSibling, full: text.scrollHeight,
                 cut: css.getPropertyValue('--lines') * parseFloat(css.lineHeight) };
      }).forEach(function (c) {
        var open = c.read.getAttribute('aria-expanded') === 'true', long = c.full > c.cut + 6;   // a few pixels over isn't a line
        c.read.hidden = !long;
        c.read.textContent = open ? 'less' : 'more';
        c.text.classList.toggle('is-cut', long && !open);
        c.text.style.maxHeight = (long && !open ? c.cut : c.full) + 'px';
      });
    }

    if (films) {
      films.addEventListener('click', function (e) {
        var btn = e.target.closest('.film__read'), date = e.target.closest('.film__date');
        if (btn) {
          btn.setAttribute('aria-expanded', btn.getAttribute('aria-expanded') === 'true' ? 'false' : 'true');
          fold();
        } else if (date) {
          var card = date.closest('.film');
          card.setAttribute('data-picked', date.getAttribute('data-day'));
          showDay(card, $$('.film__date:not(.is-hidden)', card).map(function (b) { return b.getAttribute('data-day'); }));
        } else if (next && e.target.closest('.films__next')) {
          limit += step;
          apply();
        }
      });
      // A light on the box that follows the pointer (.film::after).
      films.addEventListener('pointermove', function (e) {
        var card = e.pointerType === 'mouse' && e.target.closest('.film');
        if (!card) return;
        var box = card.getBoundingClientRect();
        card.style.setProperty('--x', e.clientX - box.left + 'px');
        card.style.setProperty('--y', e.clientY - box.top + 'px');
      });
      // Watched rather than the window: opening the side menu changes it too.
      var width = 0;
      new ResizeObserver(function (es) {
        var w = Math.round(es[0].contentRect.width);
        if (w && w !== width) { width = w; fold(); }
      }).observe(films);
      if (document.fonts && document.fonts.ready) document.fonts.ready.then(fold);
    }

    function applyView() {
      $$('.grid-view').forEach(function (el) { el.classList.toggle('is-off', state.view !== 'grid'); });
      $$('.rows-view').forEach(function (el) { el.classList.toggle('is-on', state.view === 'rows'); });
      $$('[data-view]').forEach(function (b) {
        var on = b.getAttribute('data-view') === state.view && (!!listing || state.by === 'time');
        b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on);
      });
      store.set('ctx-view', state.view);
    }

    // How many screenings an element stands for: one, unless it is a folded
    // venue card. Keeps the header agreeing with the venue chips, which count
    // screenings and are rendered before any folding happens.
    function weight(el) {
      return parseInt(el.getAttribute('data-count'), 10) || 1;
    }

    var prints = 0;      // showings on film, for that chip's count

    function matches(el) {
      var n = state.narrow;

      // A venue that folds renders twice: the collapsed card, and the films it
      // contains. Narrowing to that venue shows the films and hides the card —
      // once you have asked for Alamo, a card headed "Alamo" says nothing.
      var fold   = el.getAttribute('data-fold');
      var unfold = el.getAttribute('data-unfold');
      if (n === 'print') return !fold && el.hasAttribute('data-print');    // a folded card can't say which of its films are
      var asked  = n.indexOf('venue:') === 0 ? n.slice(6) : null;
      if (fold   && fold   === asked) return false;
      if (unfold && unfold !== asked) return false;

      if (n === 'all') return true;
      if (n.indexOf('venue:')  === 0) return el.getAttribute('data-venue')  === asked;
      if (n.indexOf('source:') === 0) return el.getAttribute('data-source') === n.slice(7);
      return true;
    }

    // Per-venue totals for the chips themselves — separate from `shown`,
    // which is what the *active* filter leaves visible. A chip's own count
    // means "how many at this venue, full stop," so it tracks `inDay`
    // (Today/Tomorrow/Week) but ignores state.narrow — Alamo's number
    // shouldn't change depending on which chip happens to be selected
    // right now. Only matters on the front page: /list/ has every day in
    // the DOM from the start, so its chip counts were already exactly
    // right and this just recomputes the same numbers.
    function tally(totals, el, inScope) {
      if (!inScope || !el.classList.contains('shot')) return;
      // A folded venue card's own count is already covered by the films it
      // stands for (data-unfold), rendered alongside it — counting both
      // would double the chip, the same reason matches() hides one or the
      // other rather than showing both.
      if (el.getAttribute('data-fold')) return;
      var v = el.getAttribute('data-venue');
      totals[v] = (totals[v] || 0) + weight(el);
      if (el.hasAttribute('data-print')) prints += weight(el);
    }

    function apply() {
      var shown = 0;
      var venueTotals = {};
      prints = 0;
      var days  = $$('.day');
      var allFilms = null;
      var inScope = function (key) {
        return state.when === 'week'
            || (state.when === 'today' && key === todayKey)
            || (state.when === 'tmrw'  && key === tmrwKey);
      };

      if (films) films.parentNode.classList.toggle('is-by-film', state.by === 'film');
      if (state.by === 'film') {
        loadFilms();
        var tallied = applyFilms(inScope);
        shown = tallied.shown; allFilms = tallied.all; venueTotals = tallied.venues;
      } else if (days.length) {
        days.forEach(function (day) {
          var inDay = inScope(day.getAttribute('data-day'));
          var visible = 0;
          var candidates = $$('.shot, .line', day);
          candidates.forEach(function (el) {
            var ok = inDay && matches(el);
            el.classList.toggle('is-hidden', !ok);
            if (ok && el.classList.contains('shot')) visible += weight(el);
            tally(venueTotals, el, inDay);
          });
          // A day whose screenings are all filtered out loses its heading
          // too — but a day with none to begin with (today, genuinely
          // empty) isn't "filtered out," it's ctx_day_section()'s own "No
          // more screenings today" line, which has no .shot to count and
          // must not be swept away by the same rule.
          day.classList.toggle('is-hidden', candidates.length > 0 && visible === 0);
          shown += visible;
        });
      } else {
        // .shot alone drives the count: each screening is rendered once per view.
        $$('.shot, .line').forEach(function (el) {
          var ok = matches(el);
          el.classList.toggle('is-hidden', !ok);
          if (ok && el.classList.contains('shot')) shown += weight(el);
          tally(venueTotals, el, true);
        });
      }

      $$('[data-narrow]').forEach(function (c) {
        var on = c.getAttribute('data-narrow') === state.narrow;
        c.classList.toggle('is-on', on); c.setAttribute('aria-pressed', on);
      });

      var allCount = $('[data-narrow="all"] .chip__n');
      if (allCount) {
        var total = 0;
        Object.keys(venueTotals).forEach(function (v) { total += venueTotals[v]; });
        allCount.textContent = allFilms === null ? total : allFilms;   // a film at two venues is still one
      }
      // Until the films arrive there's nothing to count, so the tabs stay as they are.
      if (state.by !== 'film' || $('.film', grid)) $$('[data-narrow^="venue:"]').forEach(function (c) {
        var count = venueTotals[c.getAttribute('data-narrow').slice(6)] || 0;
        var n = c.querySelector('.chip__n');
        if (n) n.textContent = count;
        // Hidden rather than removed — the front page renders every venue
        // chip up front (see index.php) so narrowing to one works even
        // before "Load another day" has loaded a day with anything at it; a chip
        // just stays out of the way until its own count says otherwise.
        // /list/ has every day loaded from the start, so a chip there never
        // actually reaches zero in the first place — this only ever fires
        // on the front page in practice.
        c.classList.toggle('is-hidden', count === 0);
      });
      var onFilm = $('[data-narrow="print"] .chip__n');
      if (onFilm) onFilm.textContent = prints;
      $$('[data-when]').forEach(function (c) {
        c.classList.toggle('is-on', c.getAttribute('data-when') === state.when);
      });
      $$('[data-by]').forEach(function (c) {
        var on = c.getAttribute('data-by') === state.by;
        c.classList.toggle('is-on', on); c.setAttribute('aria-pressed', on);
      });

      var count = $('#list-count');
      if (count) count.textContent = shown;

      var noun = $('#list-noun');
      if (noun) noun.textContent = (state.by === 'film' ? 'film' : 'screening') + (shown === 1 ? '' : 's');

      // Both surfaces share this function; only /list/ has the time control,
      // and only /list/ has a scope word to keep honest.
      var scope = $('#list-scope');
      if (scope) {
        var week = scope.getAttribute('data-week') || 'this week';
        scope.textContent = { week: week, today: 'today', tmrw: 'tomorrow' }[state.when] || week;
      }

      var empty = $('#list-empty');      // not while the films are still on their way
      if (empty) empty.style.display = shown || (state.by === 'film' && !$('.film', grid)) ? 'none' : '';
    }

    // /list/?at=<venue> arrives already narrowed — the front page's theatre
    // panels link here. An unknown venue just shows everything.
    var at = new URLSearchParams(window.location.search).get('at');
    if (at && $$('[data-narrow]').some(function (b) { return b.getAttribute('data-narrow') === 'venue:' + at; })) {
      state.narrow = 'venue:' + at;
    }
    // /list/?print=1, from the front page's On Film.
    if (new URLSearchParams(window.location.search).get('print') && $('[data-narrow="print"]')) state.narrow = 'print';

    applyView();
    apply();

    $$('[data-view]').forEach(function (b) {
      b.addEventListener('click', function () { state.view = b.getAttribute('data-view'); setBy('time'); });
    });
    $$('[data-narrow]').forEach(function (b) {
      b.addEventListener('click', function () { state.narrow = b.getAttribute('data-narrow'); limit = step; apply(); });
    });
    $$('[data-when]').forEach(function (b) {
      b.addEventListener('click', function () { state.when = b.getAttribute('data-when'); limit = step; apply(); });
    });
    function setBy(by) {
      state.by = by; store.set('ctx-by', by); limit = step;
      applyView(); apply();
      // The front page's days don't reach as far as its films do, so a theatre
      // picked by film can have nothing here. Its tab goes, so let go of it too.
      var tab = $('[data-narrow="' + state.narrow + '"]');
      if (by === 'time' && tab && tab.classList.contains('is-hidden')) { state.narrow = 'all'; apply(); }
    }
    $$('[data-by]').forEach(function (b) {
      b.addEventListener('click', function () { setBy(b.getAttribute('data-by')); });
    });

    // "Load another day" — the front page's own List module only ever renders today
    // itself; every day after that is one click, fetched from list/day.php
    // and appended as its own .day section (see ctx_day_section()) rather
    // than pre-rendered and hidden. Always present, per its own brief: not
    // conditioned on today being empty, just on there being a further day
    // list/day.php still has something for.
    var moreBtn = $('#list-more');
    var stream  = $('#day-stream');
    if (moreBtn && stream) {
      moreBtn.addEventListener('click', function () {
        var day = parseInt(moreBtn.getAttribute('data-next-day'), 10);
        moreBtn.disabled = true;
        moreBtn.textContent = 'Loading…';

        fetch('/list/day.php?day=' + day, { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data.error) throw new Error(data.error);

            stream.insertAdjacentHTML('beforeend', data.html);
            // Sheets are position:fixed and, like the account panel's own,
            // belong just inside <body> — not nested in the scrolling card
            // body a transform somewhere up that chain could one day turn
            // into their containing block instead of the viewport.
            if (data.sheets) document.body.insertAdjacentHTML('beforeend', data.sheets);

            applyView();
            apply();

            if (data.hasMore) {
              moreBtn.setAttribute('data-next-day', data.nextDay);
              moreBtn.disabled = false;
              moreBtn.textContent = 'Load another day';
            } else {
              var end = document.createElement('p');
              end.className = 'empty';
              end.textContent = 'That’s everything on The List right now.';
              moreBtn.replaceWith(end);
            }
          })
          .catch(function () {
            moreBtn.disabled = false;
            moreBtn.textContent = 'Load another day';
          });
      });
    }
  }

  // ══ The landing search ═══════════════════════════════════════════════════
  // The whole index (list/search.php) arrives once, the first time the box is
  // touched, and is filtered here from then on. Every word has to match
  // somewhere — title, director, cast, series or venue — so "hitchcock afs"
  // works. A title match outranks the rest.

  function initFinder() {
    var box = $('#finder'), q = $('#finder-q'), out = $('#finder-hits');
    if (!box || !q || !out) return;
    var MAX = 7, films = null, loading = false;

    function fold(s) {
      return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
    }
    function href(u) { return typeof u === 'string' && /^(https?:\/\/|\/(?!\/))/i.test(u) ? u : null; }

    function load() {
      if (films || loading) return;
      loading = true;
      fetch('/list/search.php', { credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (rows) {
          films = rows.map(function (f) {
            f._t = fold(f.title);
            f._all = ' ' + [f._t, fold(f.director), fold(f.cast), fold(f.series), f.year || '',
              fold(f.shows.map(function (s) { return [s.venue, s.place, s.format].join(' '); }).join(' '))].join(' ');
            return f;
          });
          loading = false; draw();
        })
        .catch(function () { loading = false; if (q.value.trim()) say('Search isn’t loading. Try again in a moment.'); });
    }

    function say(text) { out.innerHTML = '<p class="finder__say">' + esc(text) + '</p>'; out.hidden = false; }

    function draw() {
      var words = fold(q.value).split(' ').filter(Boolean);
      if (!words.length) { out.hidden = true; out.innerHTML = ''; return; }
      if (!films) { say('Looking…'); return; }

      var hits = films.filter(function (f) {
        return words.every(function (w) { return f._all.indexOf(' ' + w) !== -1; });
      });
      var phrase = words.join(' ');
      function rank(f) { return f._t.indexOf(phrase) === 0 ? 0 : (' ' + f._t).indexOf(' ' + phrase) !== -1 ? 1 : 2; }
      hits = hits.map(function (f, i) { return [rank(f), i, f]; })
                 .sort(function (a, b) { return a[0] - b[0] || a[1] - b[1]; })
                 .map(function (x) { return x[2]; });
      if (!hits.length) { say('Nothing by that name in the next four weeks.'); return; }

      out.innerHTML = hits.slice(0, MAX).map(function (f) {
        var s = f.shows[0], more = f.shows.length - 1, link = href(s.url);
        return '<a class="hit"' + (link ? ' href="' + esc(link) + '" target="_blank" rel="noopener"' : '') + '>'
          + '<span class="hit__art">' + (f.poster ? '<img src="' + esc(f.poster) + '" alt="" />' : '') + '</span>'
          + '<span class="hit__in"><span class="hit__title">' + esc(f.title) + '</span>'
          + '<span class="hit__sub">' + esc([f.director, f.year].filter(Boolean).join(' · ')) + '</span></span>'
          + '<span class="hit__when"><b>' + esc(s.day + ' ' + s.time) + '</b>'
          + '<span>' + esc([s.format, s.venue].filter(Boolean).join(' · ')) + (more ? ' · +' + more + ' more' : '') + '</span></span></a>';
      }).join('') + (hits.length > MAX ? '<p class="finder__say">' + (hits.length - MAX) + ' more. Keep typing to narrow it.</p>' : '');
      out.hidden = false;
    }

    q.addEventListener('focus', function () { load(); if (q.value.trim()) draw(); });
    q.addEventListener('input', function () { load(); draw(); });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { q.focus(); out.hidden = true; return; }
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
      var links = $$('a.hit[href]', out);
      if (out.hidden || !links.length) return;
      e.preventDefault();
      var i = links.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1);
      if (i < 0) q.focus(); else links[Math.min(i, links.length - 1)].focus();
    });
    q.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { var a = $('a.hit[href]', out); if (a && !out.hidden) a.click(); }
    });
    document.addEventListener('click', function (e) { if (!box.contains(e.target)) out.hidden = true; });
    document.addEventListener('keydown', function (e) {
      if (e.key !== '/' || e.metaKey || e.ctrlKey || e.altKey) return;
      var t = e.target;
      if (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
      e.preventDefault(); q.focus();
    });
  }

  // ══ Projector light ══════════════════════════════════════════════════════
  // The beams themselves are CSS. This is only the dust in them, on every
  // [data-dust] canvas (the landing's and the Screenings strip's): a scatter of
  // specks drifting, brightening as they turn. Runs at ~30fps, and only while
  // that canvas is on screen in a visible tab.

  function initProjector() {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    $$('[data-dust]').forEach(dustIn);
  }

  function dustIn(cv) {
    if (!cv.getContext) return;
    var g = cv.getContext('2d'), w = 0, h = 0, on = false, raf = 0, last = 0, specks = [];

    function size() {
      var dpr = Math.min(window.devicePixelRatio || 1, 2);
      w = cv.clientWidth; h = cv.clientHeight;
      cv.width = w * dpr; cv.height = h * dpr;
      g.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    function speck() {
      return { x: w - Math.random() * Math.min(w, 1520), y: Math.random() * h, r: 0.5 + Math.random() * 1.1,
               vx: -2 - Math.random() * 5, vy: -1 + Math.random() * 3.5, p: Math.random() * 6.3, s: 0.25 + Math.random() * 0.5 };
    }
    function frame(t) {
      raf = on ? requestAnimationFrame(frame) : 0;
      if (t - last < 32) return;
      var dt = Math.min((t - last) / 1000, 0.1); last = t;
      g.clearRect(0, 0, w, h);
      g.fillStyle = getComputedStyle(cv).color;
      specks.forEach(function (d) {
        d.p += d.s * dt;
        d.x += (d.vx + Math.sin(d.p * 1.7) * 3) * dt;
        d.y += (d.vy + Math.cos(d.p) * 3) * dt;
        if (d.x < Math.max(w - 1540, -4)) d.x = w + 4;
        if (d.y > h + 4) d.y = -4; else if (d.y < -4) d.y = h + 4;
        g.globalAlpha = 0.25 + 0.75 * Math.pow(Math.sin(d.p) * 0.5 + 0.5, 2);
        g.beginPath(); g.arc(d.x, d.y, d.r, 0, 6.3); g.fill();
      });
      g.globalAlpha = 1;
    }
    function run(yes) {
      on = yes;
      if (on && !raf) { last = performance.now(); raf = requestAnimationFrame(frame); }
    }

    size();
    for (var i = 0, n = h < 300 ? 40 : (w < 760 ? 34 : 68); i < n; i++) specks.push(speck());
    window.addEventListener('resize', size);
    var seen = true;
    new IntersectionObserver(function (e) { seen = e[0].isIntersecting; run(seen && !document.hidden); }).observe(cv);
    document.addEventListener('visibilitychange', function () { run(seen && !document.hidden); });
  }

  // ══ Section titles ═══════════════════════════════════════════════════════
  // CSS runs each one's scene. This only stops it while it's off screen.

  function initReels() {
    if (!window.IntersectionObserver) return;
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) { e.target.classList.toggle('is-off', !e.isIntersecting); });
    });
    $$('.reel, .wire').forEach(function (r) { io.observe(r); });
    // Tabbing to a headline scrolls its column; put it back after, or the roll runs out early.
    $$('.wire__view').forEach(function (v) { v.addEventListener('focusout', function () { v.scrollTop = 0; }); });
  }

  // ══ Overlays ═════════════════════════════════════════════════════════════

  // ══ Submit a screening ═══════════════════════════════════════════════════
  // v7/_submit.php. The poster is shrunk here first: phone photos run past what
  // the server takes, and nothing shows one wider than this.

  function initSubmit() {
    var form = $('#submit-form');
    if (!form) return;
    var err = $('#submit-err'), go = $('.submit-form__go', form), done = $('#submit-done');
    var file = $('.drop__file', form), pic = $('.drop__img', form), drop = $('#submit-drop'), off = $('#submit-unposter');
    var poster = null, ready = Promise.resolve();

    function oops(text) { err.textContent = text; err.hidden = !text; }
    function show(blob) {
      if (pic.src) URL.revokeObjectURL(pic.src);
      poster = blob;
      if (blob) pic.src = URL.createObjectURL(blob); else { pic.removeAttribute('src'); file.value = ''; }
      pic.hidden = off.hidden = !blob;
    }
    function shrink(f) {
      return createImageBitmap(f, { imageOrientation: 'from-image' }).then(function (b) {
        var k = Math.min(1, 1000 / b.width, 1500 / b.height), c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(b.width * k)); c.height = Math.max(1, Math.round(b.height * k));
        var g = c.getContext('2d');
        g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(b, 0, 0, c.width, c.height);
        return new Promise(function (ok, no) { c.toBlob(function (x) { if (x) ok(x); else no(); }, 'image/jpeg', 0.88); });
      });
    }
    function take(f) {
      if (!f) return;
      oops('');
      ready = shrink(f).then(show, function () { show(null); oops('That poster didn\u2019t work. Try a JPG or PNG.'); });
    }
    file.addEventListener('change', function () { take(file.files[0]); });
    off.addEventListener('click', function () { show(null); file.focus(); });
    ['dragover', 'dragleave', 'drop'].forEach(function (k) {
      drop.addEventListener(k, function (e) {
        e.preventDefault();
        drop.classList.toggle('is-over', k === 'dragover');
        if (k === 'drop') take(e.dataTransfer.files[0]);
      });
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var gap = $$('[required]', form).filter(function (i) { return !i.value.trim(); })[0];
      if (gap) { oops('It needs a title, a place, and a date and time.'); gap.focus(); return; }
      var label = go.textContent;
      oops(''); go.disabled = true; go.textContent = 'Sending\u2026';
      ready.then(function () {
        var data = new FormData(form);
        data.delete('poster');
        if (poster) data.append('poster', poster, 'poster.jpg');
        return fetch(form.action, { method: 'POST', body: data });
      }).then(function (r) { return r.json(); }).then(function (r) {
        if (!r.ok) { oops(r.say); return; }
        $('.submit-done__say', done).textContent = r.live ? 'It\u2019s on The List.' : 'Got it. Thank you.';
        $('.submit-done__next', done).textContent = r.live ? 'You can change it from your dashboard.'
          : 'We\u2019ll look it over, and once it\u2019s approved it goes on The List.';
        form.reset(); show(null);
        form.hidden = true; done.hidden = false; done.focus();
      }).catch(function () { oops('That didn\u2019t send. Check your connection and try again.'); })
        .then(function () { go.disabled = false; go.textContent = label; });
    });
    $('#submit-again').addEventListener('click', function () { done.hidden = true; form.hidden = false; $('#sub-title').focus(); });
    $('#sheet-submit').addEventListener('ctx:open', function () {
      if (matchMedia('(hover: hover)').matches) setTimeout(function () { if (!form.hidden) $('#sub-title').focus(); }, 60);
    });
  }

  // Add a class (v7/_classes.php): the same post, without a poster.
  // A form that posts, then gives way to a thank you. said(r) returns its two lines.
  function sends(form, err, done, gapText, said) {
    var go = $('.submit-form__go', form);
    function oops(text) { err.textContent = text; err.hidden = !text; }
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (go.disabled) return;
      var gap = $$('[required]', form).filter(function (i) { return !i.value.trim(); })[0];
      if (gap) { oops(gapText); gap.focus(); return; }
      var label = go.textContent;
      oops(''); go.disabled = true; go.textContent = 'Sending\u2026';
      fetch(form.action, { method: 'POST', body: new FormData(form) }).then(function (r) { return r.json(); }).then(function (r) {
        if (!r.ok) { oops(r.say); return; }
        var lines = said(r);
        $('.submit-done__say', done).textContent = lines[0];
        $('.submit-done__next', done).textContent = lines[1];
        form.reset(); form.hidden = true; done.hidden = false; done.focus();
      }).catch(function () { oops('That didn\u2019t send. Check your connection and try again.'); })
        .then(function () { go.disabled = false; go.textContent = label; });
    });
  }

  function initClassForm() {
    var form = $('#class-form'), done = $('#class-done');
    if (!form) return;
    sends(form, $('#class-err'), done, 'It needs a name, who\u2019s teaching, a place, a date and time, and a link.', function (r) {
      return r.live ? ['It\u2019s on the front page.', ''] : ['Got it. Thank you.', 'We\u2019ll look it over, and once it\u2019s approved it goes on the front page.'];
    });
    $('#class-again').addEventListener('click', function () { done.hidden = true; form.hidden = false; $('#cls-title').focus(); });
  }

  // The form in About.
  function initTell() {
    var form = $('#tell-form'), done = $('#tell-done');
    if (!form) return;
    sends(form, $('#tell-err'), done, 'Write something first.', function (r) {
      return ['Got it. Thank you.', r.reply ? 'If it needs an answer, we\u2019ll write back.' : ''];
    });
    $('#sheet-tell').addEventListener('ctx:open', function () {      // ready for another, after the last
      done.hidden = true; form.hidden = false;
      setTimeout(function () { $('#tell-body').focus(); }, 60);
    });
  }

  // ══ Featured Member ══════════════════════════════════════════════════════
  // Only when what was drawn is out of date; see v7/_member.php.

  function initFeatured() {
    var box = $('#star-lb[data-src]');
    if (!box) return;
    fetch(box.getAttribute('data-src')).then(function (r) { return r.ok ? r.text() : ''; })
      .then(function (html) { if (html.trim()) box.innerHTML = html; }).catch(function () {});
  }

  // In the News is all pictures, from other sites' servers. A story whose picture
  // won't load is taken away.
  function initNews() {
    $$('.clip__art').forEach(function (img) {
      function drop() { img.closest('li').remove(); }
      if (img.complete && img.currentSrc && !img.naturalWidth) drop();
      else img.addEventListener('error', drop);
    });
  }

  // ══ Saved films ══════════════════════════════════════════════════════════
  // One press saves the film, not a showing, and it stays saved after its run:
  // the popup (v7/_saved.php) lists what's playing with its times, then the rest
  // as a library, and says so when one of those turns up again. Only a calendar
  // needs a particular showing, so only "Add to calendar" asks for one.
  //
  // A member's films are kept with their account; anyone else's in this browser,
  // until they sign in. Times come from /list/showings.php and the buttons from
  // ctx_keep(). For the short keys see ctx_saved_films().

  var openSheet = function () {};      // initOverlays() fills this in

  function initSaved() {
    var sheet = $('#sheet-saved');
    if (!sheet) return;
    var KEY = 'ctx-films', title = $('#saved-title'), body = $('#saved-body'), badge = $('#saved-n'), mine = $('#saved-mine');
    var films = mine ? JSON.parse(mine.textContent) : local();
    var asking = null;                 // the film whose showings the popup is offering, instead of the list
    var listed = null, failed = false; // every film on The List, once fetched
    var MARK = '<svg viewBox="0 0 12 16" aria-hidden="true"><path d="M1.5 1.5h9v12.4L6 10.6l-4.5 3.3z"/></svg>';

    function now() { return Math.floor(Date.now() / 1000); }
    function slug(s) { return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); }   // ctx_slug()
    function attr(s) { return esc(s).replace(/"/g, '&quot;'); }
    function safe(u) { return /^(https?:\/\/|\/(?!\/))/i.test(u || '') ? u : ''; }
    // Austin's clock, wherever the reader is.
    function fmt(opts) { opts.timeZone = 'America/Chicago'; return new Intl.DateTimeFormat('en-US', opts); }
    var DAY = fmt({ weekday: 'short', month: 'short', day: 'numeric' }), TIME = fmt({ hour: 'numeric', minute: '2-digit' });
    function dayOf(t) {
      var d = DAY.format(t * 1000);
      return d === DAY.format(Date.now()) ? 'Today' : d === DAY.format(Date.now() + 864e5) ? 'Tomorrow' : d;
    }
    function timeOf(t) { return TIME.format(t * 1000).replace(':00', '').replace(/\s/g, '').toLowerCase(); }

    // ── What's saved, and what's on ──
    function local() {
      var all;
      try { all = JSON.parse(store.get(KEY)); } catch (e) {}
      return (Array.isArray(all) ? all : []).filter(function (x) { return x && x.k && x.n && x.f; });
    }
    // The rule in ctx_film_key().
    function same(a, b) { return a.k === b.k || (a.n === b.n && (/^t:/.test(a.k) || /^t:/.test(b.k))); }
    function saved(d) { return films.filter(function (x) { return same(x, d); })[0]; }
    function dataOf(el) {
      if (!el._keep) { try { el._keep = JSON.parse(el.getAttribute('data-keep')); } catch (e) { el._keep = {}; } }
      return el._keep;
    }
    function shows(d) {
      return (d.s || []).map(function (s) {
        var v = s[2] || d.v || '';
        return { id: [slug(s[4] || d.f), slug(v), slug(s[1]), s[0]].join('.'), t: s[0], place: v + (s[1] ? ', ' + s[1] : '') };
      }).filter(function (x) { return x.t > now(); });
    }
    function playing(x) {
      var all = [];
      (listed || []).forEach(function (d) { if (same(x, d)) all = all.concat(shows(d)); });
      return all.sort(function (a, b) { return a.t - b.t; });
    }

    // Kept, in whichever place. `then` hears whether it worked.
    function keep(what, list, then) {
      then = then || function () {};
      if (!mine) {
        var text = JSON.stringify(films);
        store.set(KEY, text);
        return then(store.get(KEY) === text);
      }
      post('/list/saved.php', { 'do': what, films: JSON.stringify(list) }).then(function (r) { then(!!(r && r.ok)); }).catch(function () { then(false); });
    }

    function set(x, on, then) {
      var before = films;
      films = films.filter(function (y) { return !same(x, y); });
      if (on) films.unshift(x);
      refresh();
      keep(on ? 'add' : 'remove', on ? [x] : before.filter(function (y) { return same(x, y); }), function (ok) {
        if (ok) return then && then();
        films = before;
        refresh();
        say(mine ? 'That didn’t save. Check your connection, or sign in again.' : 'Your browser isn’t letting us save that.');
      });
    }

    function look(then) {
      if (listed) return then && then();
      fetch('/list/showings.php').then(function (r) { if (!r.ok) throw 0; return r.json(); })
        .then(function (all) { listed = all; failed = false; if (then) then(); }).catch(function () { failed = true; if (then) then(); });
    }

    // Brings each film's last known showing up to date. One listed again after that
    // had gone by is playing again. `fresh` is one just saved, which can't be.
    function check(fresh) {
      if (!listed) return;
      var changed = [], back = [];
      films.forEach(function (x) {
        var on = playing(x), last = on.length ? on[on.length - 1].t : x.e || now();
        if (on.length && x.e && x.e < now() && x !== fresh) { x.b = now(); back.push(x); }
        if (last !== x.e) { x.e = last; changed.push(x); }
      });
      if (changed.length) keep('mark', changed);
      paint();
      if (back.length) say(back.length === 1 ? back[0].f + ' is playing again' : back.length + ' of your films are playing again', 'See when', function () { asking = null; openSheet('saved'); });
    }

    function paint() {
      var soon = films.filter(function (x) { return x.e > now(); }).length;
      if (badge) { badge.hidden = !soon; badge.textContent = soon; badge.parentNode.classList.toggle('is-on', films.length > 0); }
      $$('[data-act="save"]').forEach(function (b) {
        var on = films.length > 0 && !!saved(dataOf(b.closest('[data-keep]')));
        if ((b.getAttribute('aria-pressed') === 'true') === on) return;
        b.setAttribute('aria-pressed', on);
        var word = $('span', b);
        if (word) word.textContent = on ? 'Saved' : 'Save'; else b.title = on ? 'Saved' : 'Save';
      });
    }
    function refresh() { if (!asking && sheet.classList.contains('is-on')) draw(); else paint(); }

    // ── A word at the foot of the screen ──
    var toast = document.createElement('div'), gone = null, act = null;
    toast.className = 'toast'; toast.setAttribute('role', 'status');
    document.body.appendChild(toast);
    function say(text, label, then) {
      toast.innerHTML = '<span>' + esc(text) + '</span>' + (label ? '<button type="button">' + esc(label) + '</button>' : '');
      act = then;
      toast.classList.add('is-on');
      clearTimeout(gone);
      gone = setTimeout(hush, 6000);
    }
    function hush() { toast.classList.remove('is-on'); }
    toast.addEventListener('click', function (e) { if (e.target.closest('button') && act) { hush(); act(); } });
    toast.addEventListener('pointerenter', function () { clearTimeout(gone); });
    toast.addEventListener('pointerleave', function () { clearTimeout(gone); gone = setTimeout(hush, 2500); });

    function toggle(d) {
      var old = saved(d), left = shows(d);
      if (old) {
        set(old, false);
        return say('Removed ' + old.f, 'Undo', function () { set(old, true); });
      }
      var x = { k: d.k, n: d.n, f: d.f, i: d.i || null, a: now(), e: left.length ? left[left.length - 1].t : 0, b: 0 };
      set(x, true, function () { look(function () { check(x); }); });
      if (left.length) say('Saved ' + d.f, 'Add to calendar', function () { ask(d); });
      else say('Saved ' + d.f);
    }

    // ── The popup ──
    function links(x, open) {
      var url = '/list/calendar.php?id=' + encodeURIComponent(x.id);
      return '<p class="kept__cal"' + (open ? '' : ' hidden') + '><a href="' + url + '&amp;to=google" target="_blank" rel="noopener">Google Calendar</a><a href="' + url + '">Apple, Outlook or other</a></p>';
    }
    function times(list) {
      var html = '', last = '';
      list.forEach(function (x) {
        var day = dayOf(x.t);
        if (day !== last) html += '<h3 class="kept__day">' + (last = day) + '</h3>';
        html += '<div class="showing"><div><span class="kept__when">' + timeOf(x.t) + '</span> <span class="kept__where">' + esc(x.place) + '</span></div>'
              + '<button class="keepw" type="button" data-act="more" aria-expanded="' + (list.length === 1) + '">Add to calendar</button>' + links(x, list.length === 1) + '</div>';
      });
      return html;
    }
    function row(x) {
      var on = playing(x), art = '<span class="kept__art">' + (safe(x.i) ? '<img src="' + attr(x.i) + '" alt="" />' : '') + '</span>';
      var save = '<button class="keepw" type="button" data-act="save" aria-pressed="false">' + MARK + ' <span>Save</span></button>';
      var open = '<li class="kept' + (on.length ? '' : ' kept--rest') + '" data-keep="' + attr(JSON.stringify({ k: x.k, n: x.n, f: x.f, i: x.i })) + '">' + art
               + '<div class="kept__what">' + (on.length && x.b ? '<span class="kept__tag">Playing again</span>' : '') + '<span class="kept__film">' + esc(x.f) + '</span>';
      if (!on.length) return open + '</div><div class="kept__do">' + save + '</div></li>';
      return open + '<span class="kept__when">' + dayOf(on[0].t) + ', ' + timeOf(on[0].t) + '</span> <span class="kept__where">' + esc(on[0].place) + '</span></div>'
        + '<div class="kept__do">' + save + '<button class="keepw" type="button" data-act="more" aria-expanded="false">' + (on.length > 1 ? 'All ' + on.length + ' showings' : 'Add to calendar') + '</button></div>'
        + (on.length > 1 ? '<div class="kept__more" hidden>' + times(on) + '</div>' : links(on[0], false).replace('kept__cal"', 'kept__cal kept__more"')) + '</li>';
    }

    function draw() {
      var html;
      if (asking) {
        title.textContent = asking.f;
        html = times(shows(asking)) || '<p class="kepts__none">That one has already started.</p>';
      } else {
        title.textContent = 'Saved films';
        if (!films.length) {
          html = '<p class="kepts__none">Nothing saved yet. Press the bookmark on any film to keep it here. After it leaves theatres it stays in your library, and we’ll tell you if it plays again.</p>';
        } else if (!listed) {
          html = '<p class="kepts__none">' + (failed ? 'Couldn’t check what’s playing. Try again in a moment.' : 'Checking what’s playing…') + '</p>';
        } else {
          var on = films.filter(function (x) { return playing(x).length; }).sort(function (a, b) { return playing(a)[0].t - playing(b)[0].t; });
          var rest = films.filter(function (x) { return on.indexOf(x) < 0; });
          html = (on.length ? '<ul class="kepts">' + on.map(row).join('') + '</ul>' : '')
            + (rest.length ? '<h3 class="library">Your library</h3><p class="kepts__say">Not playing right now. We’ll tell you here when they are.</p><ul class="kepts">' + rest.map(row).join('') + '</ul>' : '');
        }
        html += '<p class="kepts__foot">' + (mine ? 'These are on <a href="/users/profile.php#saved">your profile</a>.'
          : '<button type="button" data-open="account" data-account="up">Sign up</button> to save films to your profile and see them on any device.' + (films.length ? ' For now they’re in this browser only.' : '')) + '</p>';
      }
      body.innerHTML = html;
      paint();
    }
    function ask(d, day) {
      hush();
      asking = d;
      openSheet('saved');
      if (day) $$('.kept__day', body).some(function (h) { if (h.textContent !== day) return false; body.scrollTop = h.offsetTop - body.offsetTop - 12; return true; });
    }

    sheet.addEventListener('ctx:open', function () {
      draw();
      body.scrollTop = 0;
      setTimeout(function () { title.focus({ preventScroll: true }); }, 60);
      if (!asking && films.length && !listed) look(function () { check(); refresh(); });
    });

    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-open="saved"]')) asking = null;
      var btn = e.target.closest('[data-act]');
      if (!btn) return;
      e.preventDefault();
      var does = btn.getAttribute('data-act');
      if (does === 'more') {                                         // whatever folds out below it
        var more = $('.kept__cal, .kept__more', btn.closest('.showing, .kept'));
        more.hidden = !more.hidden;
        return btn.setAttribute('aria-expanded', !more.hidden);
      }
      var box = btn.closest('[data-keep]'), d = dataOf(box);
      if (does === 'save') return toggle(d);
      // A film's box has a date picked: start the showings there.
      var date = $('.film__date.is-on', box.closest('.film') || box), key = date && date.getAttribute('data-day');
      ask(d, key && dayOf(Date.UTC(+key.slice(0, 4), +key.slice(4, 6) - 1, +key.slice(6), 18) / 1000));
    }, true);                                                        // before initOverlays() opens the popup

    window.addEventListener('storage', function (e) { if (e.key === KEY && !mine) { films = local(); refresh(); } });   // another tab
    [$('#day-stream'), $('.films__grid')].forEach(function (el) {    // more of The List arrived
      if (el && window.MutationObserver) new MutationObserver(function () { clearTimeout(el._t); el._t = setTimeout(paint, 60); }).observe(el, { childList: true });
    });
    paint();

    // Just signed in or up: what this browser was keeping goes with them.
    var bring = mine ? local().filter(function (x) { return !saved(x); }) : [];
    if (mine && local().length) {
      films = bring.concat(films);
      keep('add', bring, function (ok) {
        if (!ok) return;
        store.set(KEY, '[]');
        if (bring.length) say(bring.length === 1 ? bring[0].f + ' is saved to your profile now' : 'Your ' + bring.length + ' saved films are on your profile now');
      });
      refresh();
    }
    if (films.length) setTimeout(function () { look(function () { check(); refresh(); }); }, 1200);
  }

  function initOverlays() {
    var scrim = $('#scrim');
    var open = null;

    function close() {
      if (open) open.classList.remove('is-on');
      if (scrim) scrim.classList.remove('is-on');
      open = null;
    }
    function show(name) {
      var el = $('#sheet-' + name);
      if (!el) return;
      if (open && open !== el) open.classList.remove('is-on');
      el.classList.add('is-on');
      if (scrim) scrim.classList.add('is-on');
      open = el;
      el.dispatchEvent(new CustomEvent('ctx:open'));
    }
    openSheet = show;

    // Delegated rather than bound per-element: a folded card loaded later by
    // "Load another day" (see initList()) carries the same data-open trigger and its
    // own sheet, appended to the DOM well after this ran, and a direct
    // per-element binding would never see either one.
    document.addEventListener('click', function (e) {
      var opener = e.target.closest('[data-open]');
      if (opener) { e.preventDefault(); show(opener.getAttribute('data-open')); return; }
      if (e.target.closest('[data-close]')) close();
    });
    if (scrim) scrim.addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && open) close(); });
    if (location.hash === '#join') show('account');
    if (location.hash === '#submit') show('submit');
    if (location.hash === '#saved') show('saved');
    if ($('#sheet-account [data-said]')) show('account');      // a sign-in that didn't take: say so, don't just reload
  }

  // ══ On Instagram ═════════════════════════════════════════════════════════
  // A feed that rolls itself, one post at a time. The ring closing round the
  // current story is the clock: it's a CSS animation, so whatever pauses it
  // (hover, focus, off screen, tab hidden) holds the feed too. The mouse wheel is
  // left to the page, or the feed would swallow it on the way past.

  function initGram() {
    var box = $('#gram'), feed = $('#gram-feed'), row = $('#gram-stories');
    if (!box || !feed) return;
    var roll = $('.feed__roll', feed), posts = $$('.post', feed), stories = $$('.story', row), at = 0;
    var still = window.matchMedia('(prefers-reduced-motion: reduce)');

    function place() { roll.style.transform = 'translateY(' + -posts[at].offsetTop + 'px)'; }
    function go(to) {
      at = (to + posts.length) % posts.length;
      posts.forEach(function (p, i) { p.inert = i !== at; });
      // The next two posts' pictures, so nothing rolls in empty.
      [0, 1, 2].forEach(function (k) { $$('img', posts[(at + k) % posts.length]).forEach(function (i) { i.loading = 'eager'; }); });
      place();
      var h = posts[at].getAttribute('data-handle');
      stories.forEach(function (s) {
        s.classList.remove('is-on');
        if (s.getAttribute('data-handle') !== h) return;
        void s.offsetWidth;                       // same story twice: start its ring again
        s.classList.add('is-on');
        row.scrollTo({ left: s.offsetLeft - (row.clientWidth - s.offsetWidth) / 2, behavior: still.matches ? 'auto' : 'smooth' });
      });
    }

    box.addEventListener('click', function (e) {
      var b = e.target.closest('[data-gram]'), s = e.target.closest('.story');
      if (b) go(at + +b.getAttribute('data-gram'));
      if (s) {                                    // their latest; again, the one before it
        var h = s.getAttribute('data-handle'), i = at;
        if (posts[at].getAttribute('data-handle') !== h) i = -1;
        do { i = (i + 1) % posts.length; } while (posts[i].getAttribute('data-handle') !== h);
        go(i);
      }
    });
    row.addEventListener('animationend', function (e) {
      // Reduced motion ends every animation at once; there it only moves by hand.
      if (e.animationName === 'story-ring' && !still.matches) go(at + 1);
    });
    if (window.IntersectionObserver) {
      new IntersectionObserver(function (es) { box.classList.toggle('is-away', !es[0].isIntersecting); }, { threshold: 0.3 }).observe(feed);
    }
    if (window.ResizeObserver) {
      new ResizeObserver(function () {            // posts change height with the window: be there, don't roll there
        roll.style.transition = 'none'; place(); void roll.offsetWidth; roll.style.transition = '';
      }).observe(feed);
    }
    document.addEventListener('visibilitychange', function () { box.classList.toggle('is-hidden', document.hidden); });
    go(0);
  }

  // The panels beside the main column ("Panels" in v7.scss). One that's taller than the
  // window scrolls inside itself, but only once its header has come up to the bar:
  // until then the wheel moves the page, even with the pointer over it.
  function initPanels() {
    var all = $$('.side > .card, .houses__side .card:not(.gram)').map(function (c) { return { card: c, body: c.lastElementChild }; });
    if (!all.length) return;
    var line = 0, due = false;
    function look() {
      due = false;
      all.forEach(function (p) {
        var over = p.body.scrollHeight - p.body.clientHeight;
        p.card.classList.toggle('is-waiting', p.card.getBoundingClientRect().top > line + 2);
        p.card.classList.toggle('has-more', over > 2 && p.body.scrollTop < over - 2);
      });
    }
    function soon() { if (!due) { due = true; requestAnimationFrame(look); } }
    function measure() {
      line = (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--bar')) || 54) + 24;
      soon();
    }
    all.forEach(function (p) {
      p.body.addEventListener('scroll', soon, { passive: true });
      if (window.ResizeObserver) new ResizeObserver(soon).observe(p.body);
    });
    window.addEventListener('scroll', soon, { passive: true });
    window.addEventListener('resize', measure);
    measure();
  }

  // ══ The theatre map ══════════════════════════════════════════════════════
  // MapLibre and OpenFreeMap's street data (no key, no account), fetched the
  // first time the popup opens and drawn in the site's own colours. The list
  // beside it is server-rendered and works whether or not the map arrives.
  // "Near me" is worked out here in the browser; the position is never sent to us.

  function initMap() {
    var sheet = $('#sheet-map');
    if (!sheet) return;
    var LIB = 'https://unpkg.com/maplibre-gl@5.24.2/dist/maplibre-gl';
    var box = $('#map-canvas'), wait = $('#map-wait'), list = $('#map-list'), say = $('#map-say'), near = $('#map-near');
    var map = null, starting = false, drawn = null, me = null, meDot = null;
    var places = $$('.maprow', list).map(function (li) {
      return { li: li, name: li.getAttribute('data-name'), at: [+li.getAttribute('data-lng'), +li.getAttribute('data-lat')], pin: null };
    });

    function dark() { return /dark$/.test(document.documentElement.getAttribute('data-theme') || ''); }
    function tell(text) { say.textContent = text; say.hidden = !text; }

    function style() {
      var c = dark()
        ? { land: '#16140F', park: '#1C1E15', water: '#0C1519', lane: '#26221B', road: '#332D23', way: '#4F4330', text: '#B5AA92', soft: '#8A806E' }
        : { land: '#F1EDE4', park: '#E1E5D3', water: '#CBD8DA', lane: '#E3DDD0', road: '#D9D0BF', way: '#CDBB98', text: '#5F5749', soft: '#867D6D' };
      function wide(a, b) { return ['interpolate', ['exponential', 1.5], ['zoom'], 9, a, 16, b]; }
      function road(id, classes, color, width, min) {
        return { id: id, type: 'line', source: 'omt', 'source-layer': 'transportation', minzoom: min,
                 filter: ['match', ['get', 'class'], classes, true, false],
                 layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': color, 'line-width': width } };
      }
      function label(id, layer, filter, size, color, extra) {
        return { id: id, type: 'symbol', source: 'omt', 'source-layer': layer, filter: filter,
                 layout: Object.assign({ 'text-field': ['coalesce', ['get', 'name:en'], ['get', 'name']], 'text-font': ['Noto Sans Regular'], 'text-size': size, 'text-max-width': 7 }, extra || {}),
                 paint: { 'text-color': color, 'text-halo-color': c.land, 'text-halo-width': 1.4 } };
      }
      return {
        version: 8, glyphs: 'https://tiles.openfreemap.org/fonts/{fontstack}/{range}.pbf',
        sources: { omt: { type: 'vector', url: 'https://tiles.openfreemap.org/planet' } },
        layers: [
          { id: 'land', type: 'background', paint: { 'background-color': c.land } },
          { id: 'park', type: 'fill', source: 'omt', 'source-layer': 'park', paint: { 'fill-color': c.park } },
          { id: 'water', type: 'fill', source: 'omt', 'source-layer': 'water', paint: { 'fill-color': c.water } },
          { id: 'creek', type: 'line', source: 'omt', 'source-layer': 'waterway', minzoom: 11, paint: { 'line-color': c.water, 'line-width': 1.2 } },
          road('lane', ['minor', 'service'], c.lane, wide(0.2, 6), 12),
          road('street', ['tertiary', 'secondary'], c.road, wide(0.6, 9), 10),
          road('main', ['primary', 'trunk'], c.road, wide(1.2, 12), 8),
          road('way', ['motorway'], c.way, wide(1.8, 14), 5),
          label('streets', 'transportation_name', ['match', ['get', 'class'], ['primary', 'secondary', 'tertiary', 'trunk', 'minor'], true, false], 11, c.soft, { 'symbol-placement': 'line' }),
          label('areas', 'place', ['match', ['get', 'class'], ['suburb', 'neighbourhood', 'quarter'], true, false], 11, c.soft),
          label('towns', 'place', ['match', ['get', 'class'], ['city', 'town', 'village'], true, false], 14, c.text)
        ]
      };
    }

    function load() {
      return new Promise(function (ok, no) {
        if (window.maplibregl) return ok();
        var css = document.createElement('link'), js = document.createElement('script');
        css.rel = 'stylesheet'; css.href = LIB + '.css'; css.crossOrigin = 'anonymous';
        css.integrity = 'sha384-uTttxo/aOKbdE5RlD/SPzSDoDmNvGlUYPjONi2MN/b7c9HPSvW07OIuyP7uL6jxK';
        js.src = LIB + '.js'; js.crossOrigin = 'anonymous';
        js.integrity = 'sha384-X6kbdejl82fAIaiA17OIV7LfhWyT6rQvwuUjE6h1+vcrMM+DMjVkzy6lgHDrNksF';
        js.onload = ok; js.onerror = no;
        document.head.appendChild(css); document.head.appendChild(js);
      });
    }

    function frame(points, quick) {
      if (!map) return;
      var b = new maplibregl.LngLatBounds();
      points.forEach(function (p) { b.extend(p); });
      map.fitBounds(b, { padding: box.clientWidth < 500 ? 40 : 64, maxZoom: 14, duration: quick ? 0 : 900 });
    }
    function all() { return places.map(function (p) { return p.at; }); }

    function start() {
      if (map) {
        if (drawn !== dark()) { drawn = dark(); map.setStyle(style()); }
        map.resize();
        return;
      }
      if (starting) return;
      starting = true; wait.hidden = false; wait.textContent = 'Drawing the map\u2026';
      load().then(function () {
        drawn = dark();
        map = new maplibregl.Map({ container: box, style: style(), center: [-97.75, 30.32], zoom: 9.5, minZoom: 7, maxZoom: 17,
                                   dragRotate: false, pitchWithRotate: false, attributionControl: { compact: true } });
        map.touchZoomRotate.disableRotation();
        map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');
        map.once('load', function () { wait.hidden = true; });
        places.forEach(function (p) {
          var el = document.createElement('button');
          el.type = 'button'; el.className = 'pin';
          el.addEventListener('click', function (e) { e.stopPropagation(); pick(p, true); });
          p.pin = el;
          new maplibregl.Marker({ element: el, anchor: 'center' }).setLngLat(p.at).addTo(map);
        });
        number();
        if (me) { dot(); frameMe(true); } else frame(all(), true);
      }).catch(function () {
        map = null; starting = false;
        wait.hidden = false; wait.textContent = 'The map didn\u2019t load. The list still has every address.';
      });
    }

    // The list's order is the pins' numbering.
    function number() {
      places.forEach(function (p, i) {
        $('.maprow__n', p.li).textContent = i + 1;
        if (p.pin) { p.pin.textContent = i + 1; p.pin.setAttribute('aria-label', p.name); p.pin.title = p.name; }
      });
    }

    function pick(p, fromPin) {
      places.forEach(function (q) {
        q.li.classList.toggle('is-on', q === p);
        if (q.pin) { q.pin.classList.toggle('is-on', q === p); q.pin.parentNode && (q.pin.style.zIndex = q === p ? 2 : ''); }
      });
      if (fromPin) p.li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      if (map) map.flyTo({ center: p.at, zoom: Math.max(map.getZoom(), 13), duration: 900 });
    }

    function miles(a, b) {
      var r = Math.PI / 180, dy = (b[1] - a[1]) * r, dx = (b[0] - a[0]) * r;
      var h = Math.pow(Math.sin(dy / 2), 2) + Math.cos(a[1] * r) * Math.cos(b[1] * r) * Math.pow(Math.sin(dx / 2), 2);
      return 7917.5 * Math.asin(Math.sqrt(h));
    }

    function dot() {
      if (!map || !me) return;
      if (!meDot) {
        var el = document.createElement('div');
        el.className = 'pin-me'; el.setAttribute('role', 'img'); el.setAttribute('aria-label', 'You are here');
        meDot = new maplibregl.Marker({ element: el }).setLngLat(me).addTo(map);
      }
      meDot.setLngLat(me);
    }
    // You and the three nearest; from out of town, just the theatres.
    function frameMe(quick) {
      if (places[0].far > 60) return frame(all(), quick);
      frame([me].concat(places.slice(0, 3).map(function (p) { return p.at; })), quick);
    }

    function found(pos) {
      near.disabled = false;
      me = [pos.coords.longitude, pos.coords.latitude];
      places.forEach(function (p) {
        p.far = miles(me, p.at);
        $('.maprow__far', p.li).textContent = (p.far < 10 ? p.far.toFixed(1) : Math.round(p.far)) + ' mi';
        p.li.classList.remove('is-on'); if (p.pin) p.pin.classList.remove('is-on');
      });
      places.sort(function (a, b) { return a.far - b.far; });
      places.forEach(function (p) { list.appendChild(p.li); });
      list.scrollTop = 0; list.parentNode.scrollTop = 0;
      number(); dot(); frameMe();
      tell(places[0].far > 60
        ? 'You\u2019re about ' + Math.round(places[0].far) + ' miles away. Come visit.'
        : closest() + ' Distances are in a straight line.');
    }
    function closest() {
      var first = places[0], open = places.filter(function (p) { return !p.li.hasAttribute('data-quiet'); })[0];
      return !open || open === first ? first.name + ' is the closest.'
        : first.name + ' is the closest, but nothing\u2019s listed there. ' + open.name + ' is next.';
    }
    function lost(err) {
      near.disabled = false;
      tell(err && err.code === 1
        ? 'Your browser is blocking location for this site. Allow it in the address bar, then try again.'
        : 'Couldn\u2019t work out where you are. Try again in a moment.');
    }

    near.addEventListener('click', function () {
      if (!navigator.geolocation) return lost();
      near.disabled = true; tell('Finding you\u2026');
      navigator.geolocation.getCurrentPosition(found, lost, { timeout: 12000, maximumAge: 60000 });
    });
    places.forEach(function (p) { $('.maprow__go', p.li).addEventListener('click', function () { pick(p); }); });
    sheet.addEventListener('ctx:open', start);
  }

  // ══ Composer ═════════════════════════════════════════════════════════════

  function initComposer() {
    var area = $('#compose-area'), send = $('#compose-send'),
        count = $('#compose-count'), feed = $('#notes');
    if (!area || !send) return;
    var LIMIT = 600;

    area.addEventListener('input', function () {
      if (count) count.textContent = area.value.length + '/' + LIMIT;
      send.disabled = !area.value.trim();
    });

    send.addEventListener('click', function () {
      var content = area.value.trim();
      if (!content) return;
      send.disabled = true;
      var label = send.textContent;
      send.textContent = '…';

      post('/posts/quick.php', { type: 'post', content: content, title: '', subtitle: '' })
        .then(function (res) {
          if (!res || !res.success || !res.post) throw new Error('rejected');
          var p = res.post;
          area.value = '';
          if (count) count.textContent = '0/' + LIMIT;
          if (feed) {
            var el = document.createElement('div');
            el.className = 'note';
            el.setAttribute('data-post-id', p.id);
            el.innerHTML =
              '<button class="note__del" data-post-id="' + p.id + '" title="Delete">&times;</button>' +
              '<div class="note__text">' + esc(p.content).replace(/\n/g, '<br>') + '</div>' +
              '<div class="note__meta"><span>' + esc(p.author_name || 'You') + '</span><span>just now</span></div>';
            feed.insertBefore(el, feed.firstChild);
          }
        })
        .catch(function () { area.placeholder = 'Could not post — try again.'; })
        .then(function () { send.textContent = label; send.disabled = !area.value.trim(); });
    });
  }

  // ══ Notes — two-step delete ══════════════════════════════════════════════

  function initNotes() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('.note__del') : null;
      if (!btn) return;
      e.stopPropagation();

      var card = btn.closest('.note'), pid = btn.getAttribute('data-post-id');

      if (!btn.classList.contains('is-confirming')) {
        btn.textContent = 'delete?';
        btn.classList.add('is-confirming');
        setTimeout(function () {
          if (btn.classList.contains('is-confirming')) {
            btn.innerHTML = '&times;'; btn.classList.remove('is-confirming');
          }
        }, 2500);
        return;
      }

      btn.textContent = '…'; btn.disabled = true;
      post('/posts/quick.php', { type: 'delete', post_id: pid })
        .then(function (res) {
          if (!res || !res.success) throw new Error('rejected');
          card.style.transition = 'opacity 180ms linear';
          card.style.opacity = '0';
          setTimeout(function () { card.remove(); }, 190);
        })
        .catch(function () {
          btn.innerHTML = '&times;'; btn.disabled = false; btn.classList.remove('is-confirming');
        });
    });
  }

  // ══ Join ═════════════════════════════════════════════════════════════════

  // "You are…": a browser can require one checkbox, but not one of several.
  function initRoles() {
    $$('[data-roles]').forEach(function (set) {
      var boxes = $$('input', set);
      function check() { boxes[0].setCustomValidity(boxes.some(function (b) { return b.checked; }) ? '' : 'Tick at least one.'); }
      set.addEventListener('change', check);
      check();
    });
  }

  // The popup's four parts (sign up, sign in, forgotten password, "check your email")
  // share one ticket. data-account="up" and so on, anywhere on the page, turns to that part.
  function initJoin() {
    var sheet = $('#sheet-account');
    if (!sheet) return;
    var panes = $$('[data-pane]', sheet), tix = $('[data-tix]', sheet), typed = '';

    function pane() { return $('[data-pane]:not([hidden])', sheet); }
    function first() {
      var p = pane(), boxes = $$('.field__input', p);
      (boxes.filter(function (i) { return !i.value; })[0] || boxes[0] || p).focus();
    }
    function turn(which) {
      panes.forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== which; });
      $('[data-tix-title]', tix).textContent = pane().getAttribute('data-title');
      $$('.account__err', sheet).forEach(function (e) { e.hidden = true; });
      var email = $('input[type=email]', pane());
      if (email && typed) { email.value = typed; email.dispatchEvent(new Event('input')); }
    }
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-account]');
      if (!b) return;
      turn(b.getAttribute('data-account'));
      if (!b.hasAttribute('data-open')) first();
    });
    sheet.addEventListener('ctx:open', function () { setTimeout(first, 60); });

    // One email between them, printed on the ticket as it's typed.
    $$('input[type=email]', sheet).forEach(function (i) {
      i.addEventListener('input', function () { typed = i.value.trim(); print(tix, 'for', typed); });
    });

    // Says so as soon as an address turns out to be taken, with the way in beside it.
    var email = $('#j-email'), taken = $('#j-taken'), timer = null;
    email.addEventListener('input', function () {
      clearTimeout(timer);
      taken.hidden = true;
      email.classList.remove('field__input--ok', 'field__input--bad');
      var value = email.value.trim();
      if (value) timer = setTimeout(function () {
        post('/dashboard/signup.php?action=check_email', { email: value }).then(function (res) {
          if (email.value.trim() !== value || !res.valid) return;
          email.classList.add(res.available ? 'field__input--ok' : 'field__input--bad');
          taken.hidden = res.available;
        }).catch(function () {});
      }, 400);
    });

    var msgs = { '100': 'That email and password don\u2019t match.',
                 '102': 'Fill in both boxes.',
                 '103': 'That email doesn\u2019t look right.',
                 '104': 'That email has an account already.',
                 '109': 'Too many tries. Wait a while and try again.',
                 '110': 'Passwords need 8 to 72 characters.' };
    function send(form, url, wait, done) {
      var btn = $('[type=submit]', form), err = $('.account__err', form), label = btn.textContent;
      function no(text) {
        err.textContent = text; err.hidden = false; err.classList.remove('account__err--soft');
        btn.textContent = label; btn.disabled = false;
      }
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (btn.disabled) return;
        err.hidden = true; btn.textContent = wait; btn.disabled = true;
        var d = new FormData(form); d.set('ajax', '1');
        post(url, d).then(function (res) {
          if (res.success || res.ok) { done(res); return; }
          no(res.say || msgs[res.error] || 'Something went wrong. Try again.');
        }).catch(function () { no('That didn\u2019t go through. Try again.'); });
      });
      return function () { btn.textContent = label; btn.disabled = false; };
    }
    function go(to) { tear(tix, function () { if (to) location.href = to; else location.reload(); }); }

    // A new account has no name yet, so / asks for it (_gate.php).
    send($('#join-form'), '/dashboard/signup.php?action=signup', 'Signing you up\u2026', function () { go('/'); });
    send($('#signin-form'), '/dashboard/signup.php?action=login', 'Signing you in\u2026', function () { go(sheet.getAttribute('data-next')); });
    var again = send($('#forgot-form'), '/dashboard/signup.php?action=forgot', 'Sending\u2026', function (res) {
      again();
      turn('sent');
      $('[data-sent-to]', sheet).textContent = typed;
      var peek = $('.gate__dev', sheet);
      peek.hidden = !res.peek;
      if (res.peek) $('a', peek).href = res.peek;
      pane().focus();
    });
  }

  // ══ The ticket ═══════════════════════════════════════════════════════════
  // _ticket.php. Prints what's typed; the stub comes off when you're let in.

  function print(tix, line, text) {
    var el = $('[data-tix-' + line + ']', tix);
    el.textContent = text || el.getAttribute('data-blank') || '';
  }
  function tear(tix, then) {
    var still = !tix || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (tix) tix.classList.add('is-torn');
    setTimeout(then, still ? 0 : 620);
  }
  function initTicket() {
    document.addEventListener('click', function (e) {      // see the password
      var b = e.target.closest('[data-eye]');
      if (!b) return;
      var i = $('input', b.parentNode), show = i.type === 'password';
      i.type = show ? 'text' : 'password';
      b.textContent = show ? 'Hide' : 'Show';
      b.setAttribute('aria-pressed', show);
      b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
    var tix = $('.gate [data-tix]'), form = $('.gate form[data-prints]');
    if (form) form.addEventListener('input', function () {
      print(tix, 'for', $('#g-name', form).value.trim() || $('[data-tix-for]', tix).getAttribute('data-was'));
      print(tix, 'also', $$('input[type=checkbox]:checked', form).map(function (c) { return c.value; }).join(', '));
    });
    if (tix) $('[data-tix-for]', tix).setAttribute('data-was', $('[data-tix-for]', tix).textContent);
    $$('form[data-tear]').forEach(function (f) {
      var pw = $('input[type=password]', f);
      f.addEventListener('submit', function (e) {
        if (pw && pw.value.length < 8) return;             // the page will say why
        e.preventDefault();
        tear(tix, function () { f.submit(); });            // submit() doesn't come back through here
      });
    });
  }

  // ══ Folded lists, on phones ══════════════════════════════════════════════
  // [data-fold] shows its first screenful there, and the rest when asked.

  function initFolds() {
    if (!window.matchMedia('(max-width: 760px)').matches) return;
    $$('[data-fold]').forEach(function (box) {
      if (box.scrollHeight < 640) return;
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'fold__go'; b.textContent = box.getAttribute('data-fold');
      box.classList.add('is-folded');
      box.appendChild(b);
      function open() {
        if (!box.classList.contains('is-folded')) return;
        box.style.maxHeight = box.scrollHeight + 'px';
        box.classList.remove('is-folded');
        b.remove();
        setTimeout(function () { box.style.maxHeight = 'none'; }, 500);
      }
      b.addEventListener('click', open);
      box.addEventListener('focusin', function (e) { if (e.target !== b && e.target.matches(':focus-visible')) open(); });
    });
  }

  // ══ Theatre ══════════════════════════════════════════════════════════════

  // The sync itself, shared by the overlay on the front page and the standalone
  // theatre pages. Carried over from theatre_1(): park pre-show, seek to
  // elapsed, muted autoplay, correct drift beyond 2s every 3s, snap back on
  // scrub. Written once so the two surfaces can never drift apart.

  function startSync(playerId, stageId) {
    var showtime = window.CTX_SHOWTIME || 0,
        dur      = window.CTX_DUR || 0,
        filename = window.CTX_FILE || '';
    if (!showtime || !filename || typeof videojs === 'undefined') return;

    var player = videojs(playerId);

    player.ready(function () {
      var diff = Math.floor(Date.now() / 1000 - showtime);
      if (diff < 0 || diff >= dur) return;   // pre-show, or over

      // The markup says preload="none" so the front page never pulls a 250MB
      // film just because the theatre card is on screen. The cost is that the
      // browser then fetches nothing on its own — loadedmetadata never fires
      // and everything below waits on an event that will not come. Now that
      // there is something to play, ask for the metadata.
      player.preload('auto');

      // stream.php serves HTTP range requests — required for seeking.
      player.src({ type: 'video/mp4', src: '/motw/stream.php?f=' + encodeURIComponent(filename) });

      function seek() {
        player.muted(true);
        player.currentTime(Math.floor(Date.now() / 1000 - showtime));
        player.one('seeked', function () {
          var done = function () {
            setTimeout(function () { if (player.muted()) nudge(player, stageId); }, 500);
          };
          // Only some techs return a promise from play().
          var p = player.play();
          if (p && p.then) p.then(done).catch(function () { player.muted(false); });
          else done();
        });
      }

      // On a warm cache the metadata can already be in hand, and one() would
      // then wait for an event that has been and gone.
      if (player.readyState() >= 1) seek();
      else player.one('loadedmetadata', seek);
    });

    // Pre-show: reload when the showtime arrives.
    if (Date.now() / 1000 < showtime) {
      var wait = setInterval(function () {
        if (Date.now() / 1000 >= showtime) { clearInterval(wait); location.reload(); }
      }, 5000);
    }

    setInterval(function () {
      var d = Math.floor(Date.now() / 1000 - showtime);
      if (d < 0 || d >= dur) return;
      if (Math.abs(Math.floor(player.currentTime()) - d) > 2) player.currentTime(d);
    }, 3000);

    var el = document.getElementById(playerId);
    if (el) ['mouseup', 'touchend'].forEach(function (evt) {
      el.addEventListener(evt, function () {
        var d = Math.floor(Date.now() / 1000 - showtime);
        if (d >= 0 && d < dur) player.currentTime(d);   // the showtime is the showtime
      });
    });

    controls(player);
    return player;
  }

  function nudge(player, stageId) {
    var stage = document.getElementById(stageId || 'theatre-stage');
    if (!stage) return;
    var b = document.createElement('button');
    b.className = 'btn';
    b.textContent = 'Click to unmute';
    b.style.cssText = 'position:absolute;bottom:20px;right:20px;z-index:20;';
    stage.appendChild(b);
    b.addEventListener('click', function () { player.muted(false); b.remove(); });
  }

  function controls(player) {
    var mute = $('#ctrl-mute'), vol = $('#ctrl-vol'), full = $('#ctrl-full');
    if (mute) mute.addEventListener('click', function () {
      var m = !player.muted(); player.muted(m);
      mute.innerHTML = '<i class="fa-solid fa-volume-' + (m ? 'xmark' : 'high') + '"></i>';
    });
    if (vol) vol.addEventListener('input', function () {
      player.volume(parseFloat(vol.value));
      if (parseFloat(vol.value) > 0 && player.muted()) {
        player.muted(false);
        if (mute) mute.innerHTML = '<i class="fa-solid fa-volume-high"></i>';
      }
    });
    if (full) full.addEventListener('click', function () {
      if (player.isFullscreen()) player.exitFullscreen(); else player.requestFullscreen();
    });
  }

  // ══ Screening room (/th1/, /th2/) ════════════════════════════════════════
  // A page rather than an overlay, so playback starts on load.

  function initScreening() {
    if (!$('#screening-player')) return;
    startSync('screening-player', 'screening-stage');
  }

  // ══ Theatre overlay (front page) ═════════════════════════════════════════

  // A muted, controls-free mirror of the real playback in the card's own
  // thumbnail slot — same diff-from-showtime math startSync() uses, reimplemented
  // against a plain <video> rather than shared with it. The two players have
  // nothing else in common: this one has no controls to wire up, never
  // unmutes, and never waits for a pre-show start, so folding it into
  // startSync() would mean threading those differences through a function
  // that already works for the two players that do need them.
  function startCardPreview(el) {
    var showtime = window.CTX_SHOWTIME || 0,
        dur      = window.CTX_DUR || 0,
        filename = window.CTX_FILE || '';
    if (!el || !showtime || !filename) return;

    var diff = Math.floor(Date.now() / 1000 - showtime);
    if (diff < 0 || diff >= dur) return;   // not actually live

    el.preload = 'auto';
    el.src = '/motw/stream.php?f=' + encodeURIComponent(filename);

    function seek() {
      el.muted = true;
      el.currentTime = Math.floor(Date.now() / 1000 - showtime);
      var p = el.play();
      if (p && p.catch) p.catch(function () {});
    }
    if (el.readyState >= 1) seek();
    else el.addEventListener('loadedmetadata', seek, { once: true });

    setInterval(function () {
      var d = Math.floor(Date.now() / 1000 - showtime);
      if (d < 0 || d >= dur) return;
      if (Math.abs(Math.floor(el.currentTime) - d) > 2) el.currentTime = d;
    }, 3000);
  }

  function initTheatre() {
    var shell = $('#theatre');
    if (!shell) return;
    var started = false;

    var preview = $('#theatre-card-preview');
    if (preview) startCardPreview(preview);

    function open() {
      shell.classList.add('is-on');
      if (!started) { started = true; startSync('theatre-player', 'theatre-stage'); }
    }
    function close() { shell.classList.remove('is-on'); }

    var t = $('#theatre-card'); if (t) t.addEventListener('click', open);
    var c = $('#theatre-close'); if (c) c.addEventListener('click', close);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && shell.classList.contains('is-on')) close();
    });
  }


  // ══ Copy link ════════════════════════════════════════════════════════════
  // Replaces the old Instagram share button, which pointed at "#" — Instagram
  // has no web share endpoint, and copy-link is what people actually use.

  function copyText(text, done) {
    function old() {   // where the clipboard isn't offered (a plain http address)
      var t = document.createElement('textarea'), ok = false;
      t.value = text;
      t.style.cssText = 'position:fixed;opacity:0;';
      document.body.appendChild(t);
      t.select();
      try { ok = document.execCommand('copy'); } catch (e) {}
      t.remove();
      done(ok);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(function () { done(true); }, old);
    else old();
  }

  // An email or phone on a profile: pressing it copies it.
  function initCopy() {
    $$('[data-copy]').forEach(function (b) {
      var said = $('[role="status"]', b), back;
      b.addEventListener('click', function () {
        copyText(b.getAttribute('data-copy'), function (ok) {
          said.textContent = ok ? 'Copied' : 'Couldn’t copy';
          clearTimeout(back);
          back = setTimeout(function () { said.textContent = ''; }, 2000);
          b.focus();
        });
      });
    });
  }

  function initCopyLink() {
    var btn = $('#copy-link');
    if (!btn) return;

    btn.addEventListener('click', function () {
      var url  = btn.getAttribute('data-url') || location.href;
      copyText(url, function (ok) {
        if (!ok) return;
        var was = btn.innerHTML;
        btn.classList.add('is-done');
        btn.innerHTML = '<i class="fa-solid fa-check"></i>';
        setTimeout(function () { btn.classList.remove('is-done'); btn.innerHTML = was; }, 1600);
      });
    });
  }

  // ══ Edit your profile (v7/_edit.php) ═════════════════════════════════════
  // Pictures are saved as soon as they're picked, the rest with the form.

  function initEdit() {
    var sheet = $('#sheet-edit');
    if (!sheet) return;
    var say = $('#edit-pic'), WHY = { too_large: 'That one is over 5MB. Try a smaller one.', invalid_type: 'That needs to be a JPG, PNG, WebP or GIF.' };
    function send(what, file) {
      var fd = new FormData();
      if (file) fd.append(what === 'photo' ? 'photo' : 'image', file);
      say.textContent = file ? 'Uploading\u2026' : 'Removing\u2026';
      fetch('/dashboard/profile.php?action=upload_' + what + (file ? '' : '&remove=1'), { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          if (!r.success) { say.textContent = WHY[r.error] || 'That didn\u2019t work. Try again.'; return; }
          location.href = location.pathname + '?edit=1';
        }).catch(function () { say.textContent = 'That didn\u2019t work. Try again.'; });
    }
    $$('[data-pic]', sheet).forEach(function (i) { i.addEventListener('change', function () { if (i.files[0]) send(i.getAttribute('data-pic'), i.files[0]); }); });
    $$('[data-unpic]', sheet).forEach(function (b) { b.addEventListener('click', function () { send(b.getAttribute('data-unpic')); }); });
    if (sheet.hasAttribute('data-now')) {
      openSheet('edit');
      history.replaceState(null, '', location.pathname);   // so a reload doesn't open it again
    }
  }

  // Their four favorites, in the same form. Nothing is kept until Save.
  function initFaves() {
    var set = $('[data-faves]');
    if (!set) return;
    var row = $('.faves__in', set), find = $('.faves__find', set), input = $('input', find), hits = $('.faves__hits', set), say = $('.faves__say', set);
    var films = JSON.parse(set.getAttribute('data-faves')).map(function (f) { return { v: f.link, title: f.title, year: f.year, poster: f.poster }; });
    var found = [], wait = null, asked = 0;

    function draw() {
      row.innerHTML = '<input type="hidden" name="faves_sent" value="1" />' + [0, 1, 2, 3].map(function (i) {
        var f = films[i];
        if (!f) return '<button class="faves__slot" type="button" data-add aria-label="Add a favorite"><i class="fa-solid fa-plus" aria-hidden="true"></i></button>';
        return '<div class="faves__film" title="' + attr(f.title) + '"><input type="hidden" name="faves[]" value="' + attr(f.v) + '" />'
          + (f.poster ? '<img src="' + attr(f.poster) + '" alt="' + attr(f.title) + '" />' : '<span>' + esc(f.title) + '</span>')
          + '<button type="button" data-off="' + i + '" aria-label="Remove ' + attr(f.title) + '"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>';
      }).join('');
      find.hidden = films.length > 3;
    }
    function attr(s) { return esc(s).replace(/"/g, '&quot;'); }
    function shut() { clearTimeout(wait); asked++; found = []; hits.hidden = true; hits.innerHTML = ''; say.textContent = ''; }
    function look() {
      var q = input.value.trim(), me = ++asked;
      if (q.length < 2) { shut(); return; }
      fetch('/list/film_search.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw 0; return r.json(); })
        .then(function (r) {
          if (me !== asked) return;   // they've typed on since
          found = r.films;
          hits.innerHTML = found.map(function (f, i) {
            return '<li><button type="button" data-hit="' + i + '">' + (f.poster ? '<img src="' + attr(f.poster) + '" alt="" />' : '<i></i>')
              + '<span>' + esc(f.title) + (f.year ? ' <small>' + f.year + '</small>' : '') + '</span></button></li>';
          }).join('');
          hits.hidden = !found.length;
          say.textContent = found.length ? '' : 'Nothing by that name.';
        }).catch(function () { if (me === asked) { shut(); say.textContent = 'The search didn\u2019t work. Try again.'; } });
    }
    function add(f) {
      var v = String(f.id);
      if (films.some(function (x) { return x.v === v || x.v === 'https://letterboxd.com/tmdb/' + v + '/' || (x.title === f.title && String(x.year) === String(f.year)); })) { shut(); say.textContent = 'That one\u2019s already there.'; return; }
      films.push({ v: v, title: f.title, year: f.year, poster: f.poster && f.poster.replace('/w92/', '/w300/') });
      input.value = ''; shut(); draw();
      if (films.length < 4) input.focus(); else $('[data-off="3"]', row).focus();
    }
    input.addEventListener('input', function () { clearTimeout(wait); wait = setTimeout(look, 250); });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); if (found[0]) add(found[0]); }   // not Save
      else if (e.key === 'Escape' && !hits.hidden) { e.stopPropagation(); shut(); }
      else if (e.key === 'ArrowDown' && found[0]) { e.preventDefault(); $('button', hits).focus(); }
    });
    hits.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.stopPropagation(); shut(); input.focus(); return; }
      var way = e.key === 'ArrowDown' ? 'nextElementSibling' : e.key === 'ArrowUp' ? 'previousElementSibling' : null;
      if (!way) return;
      e.preventDefault();
      var li = e.target.closest('li')[way];
      (li ? $('button', li) : way === 'previousElementSibling' ? input : e.target).focus();
    });
    set.addEventListener('click', function (e) {
      var hit = e.target.closest('[data-hit]'), off = e.target.closest('[data-off]');
      if (hit) add(found[+hit.getAttribute('data-hit')]);
      else if (off) { films.splice(+off.getAttribute('data-off'), 1); draw(); input.focus(); }
      else if (e.target.closest('[data-add]')) input.focus();
    });
    var pick = $('[data-to="#faves"]');   // the profile's own button: open the popup there
    if (pick) pick.addEventListener('click', function () { setTimeout(function () { set.scrollIntoView({ block: 'center' }); input.focus({ preventScroll: true }); }, 60); });
    draw();
  }

  // ══ Films members made (v7/member_films.php) ═════════════════════════════

  function initFilms() {
    // YouTube and Vimeo play where the still was. Nothing of theirs loads until then.
    document.addEventListener('click', function (e) {
      var art = e.target.closest ? e.target.closest('[data-play]') : null;
      if (!art || e.metaKey || e.ctrlKey || e.shiftKey) return;
      e.preventDefault();
      var box = document.createElement('div'), f = document.createElement('iframe');
      box.className = 'mfilm__art';
      f.src = art.getAttribute('data-play'); f.title = art.getAttribute('aria-label').replace(/^Play /, '');
      f.allow = 'autoplay; fullscreen; picture-in-picture'; f.allowFullscreen = true;
      box.appendChild(f); art.parentNode.replaceChild(box, art); f.focus();
    });

    var form = $('#film-form'), err = $('#film-err'), off = $('#film-remove');
    if (!form) return;
    var go = $('.submit-form__go', form);
    $$('[data-film]').forEach(function (b) {
      b.addEventListener('click', function () {
        var x = JSON.parse(b.getAttribute('data-film') || '{}');
        form.reset(); err.hidden = true;
        ['id', 'title', 'year', 'did', 'url', 'about'].forEach(function (k) { form.elements[k].value = x[k] || ''; });
        $('#film-title').textContent = x.id ? 'Edit this film' : 'Add a film';
        off.hidden = !x.id; off.textContent = 'Remove this film';
      });
    });
    function send(data, button, busy) {
      var label = button.textContent;
      err.hidden = true; button.disabled = true; button.textContent = busy;
      fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (r) {
          if (r.ok) { location.hash = 'films'; location.reload(); return; }
          err.textContent = r.say; err.hidden = false; button.disabled = false; button.textContent = label;
        }).catch(function () { err.textContent = 'That didn\u2019t send. Check your connection and try again.'; err.hidden = false; button.disabled = false; button.textContent = label; });
    }
    form.addEventListener('submit', function (e) { e.preventDefault(); if (!go.disabled) send(new FormData(form), go, 'Saving\u2026'); });
    off.addEventListener('click', function () {
      if (off.textContent !== 'Press again to remove it') { off.textContent = 'Press again to remove it'; return; }
      var d = new FormData(); d.append('id', form.elements.id.value); d.append('do', 'remove');
      send(d, off, 'Removing\u2026');
    });
  }

  // ══ Jobs (jobs/index.php) ════════════════════════════════════════════════

  function initJobs() {
    var box = $('#jobs');
    if (!box) return;
    var tabs = $$('[data-kind]', box);
    tabs.forEach(function (t) { t.addEventListener('click', function () {
      var k = t.getAttribute('data-kind');
      tabs.forEach(function (x) { x.setAttribute('aria-pressed', x === t ? 'true' : 'false'); });
      $$('.job', box).forEach(function (j) { j.hidden = k !== 'all' && j.getAttribute('data-tags').split(' ').indexOf(k) === -1; });
    }); });
    function linked() {      // /jobs#job-12
      var j = /^#job-\d+$/.test(location.hash) && $(location.hash);
      if (j) { j.hidden = false; j.open = true; j.scrollIntoView({ block: 'center' }); }
    }
    window.addEventListener('hashchange', linked);
    linked();

    var form = $('#job-form'), err = $('#job-err'), off = $('#job-remove');
    if (!form) return;
    var go = $('.submit-form__go', form), rate = $('#jb-rate-row');
    function pay() { rate.hidden = !!$('[name="paid"][value="0"]:checked', form); }
    form.addEventListener('change', pay);
    $$('[data-job]').forEach(function (b) {
      b.addEventListener('click', function () {
        var x = JSON.parse(b.getAttribute('data-job') || '{}');
        form.reset(); err.hidden = true;
        form.elements.id.value = x.id || '';
        ['title', 'kind', 'rate', 'place', 'dates', 'body', 'reach', 'until'].forEach(function (k) { if (x[k]) form.elements[k].value = x[k]; });
        if (x.id) $('[name="paid"][value="' + x.paid + '"]', form).checked = true;
        pay();
        $('#job-title').textContent = x.down ? 'Post it again' : x.id ? 'Edit your post' : 'Post a job';
        go.textContent = x.id && !x.down ? 'Save' : 'Post it';
        off.hidden = !x.id || x.down; off.textContent = 'Take it down';
      });
    });
    function oops(text) { err.textContent = text; err.hidden = false; }
    function send(data, button, busy) {
      var label = button.textContent;
      err.hidden = true; button.disabled = true; button.textContent = busy;
      fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (r) {
          if (r.ok) { location.href = location.pathname; return; }
          oops(r.say); button.disabled = false; button.textContent = label;
        }).catch(function () { oops('That didn\u2019t send. Check your connection and try again.'); button.disabled = false; button.textContent = label; });
    }
    form.addEventListener('submit', function (e) { e.preventDefault(); if (!go.disabled) send(new FormData(form), go, 'Sending\u2026'); });
    off.addEventListener('click', function () {
      if (off.textContent !== 'Press again to take it down') { off.textContent = 'Press again to take it down'; return; }
      var d = new FormData(); d.append('id', form.elements.id.value); d.append('do', 'remove');
      send(d, off, 'Taking it down\u2026');
    });
  }

  // "Send it again", for the link that confirms an email.
  // Deleting your account (v7/_leave.php). The button wakes up once the word is typed.
  function initLeave() {
    var form = $('#leave-form');
    if (!form) return;
    var word = $('#leave-word'), pw = $('#leave-pw'), err = $('#leave-err'), go = $('[type="submit"]', form), busy = false;
    function ready() { go.disabled = busy || word.value.trim().toLowerCase() !== 'delete' || !pw.value; }
    function no(t) { err.textContent = t; err.hidden = !t; }
    form.addEventListener('input', function () { no(''); ready(); });
    $('#sheet-leave').addEventListener('ctx:open', function () { form.reset(); no(''); ready(); });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (go.disabled) return;
      busy = true; ready(); go.textContent = 'Deleting\u2026';
      var back = function (t) { busy = false; ready(); go.textContent = 'Delete my account'; no(t); };
      post('/dashboard/leave.php', { word: word.value, pw: pw.value })
        .then(function (r) { if (r.ok) location.replace('/?bye=1'); else back(r.say); })
        .catch(function () { back('That didn\u2019t work. Try again.'); });
    });
  }

  // The logo's colors glitch a little, for as long as the page is open (v7/_mark.php): a hum
  // too small to see as movement, and every few seconds a twitch of two or three quick jumps.
  function initMark() {
    var m = $('.mark');
    if (!m || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var rnd = function (a, b) { return a + Math.random() * (b - a); };
    function put(p, q) { m.style.setProperty('--p', p.toFixed(1)); m.style.setProperty('--q', q.toFixed(1)); }
    function twitch(n, side) {
      if (!n) { put(27, 0); return; }
      if (side) put(27 + rnd(-3, 3), (n % 2 ? 1 : -1) * rnd(5, 9));
      else put(n % 2 ? rnd(33, 42) : rnd(14, 18), 0);
      setTimeout(function () { twitch(n - 1, side); }, 90);
    }
    var next = Date.now() + 1500;
    setInterval(function () {
      if (document.hidden) return;
      if (Date.now() < next) { put(27 + rnd(-4, 4), 0); return; }
      next = Date.now() + rnd(1600, 4600);
      twitch(Math.random() < 0.5 ? 2 : 3, Math.random() < 0.35);
    }, 280);
  }

  function initResend() {
    $$('[data-resend]').forEach(function (b) {
      b.addEventListener('click', function () {
        var say = $('.resend__say', b.parentNode);
        b.disabled = true;
        post('/dashboard/signup.php?action=resend', {}).then(function (r) { say.textContent = r.say; b.disabled = r.ok; })
          .catch(function () { say.textContent = 'That didn\u2019t send. Try again.'; b.disabled = false; });
      });
    });
  }

  // ══ Profile — Letterboxd connect ════════════════════════════════════════
  // Favourites and recent watches need a fresh scrape to show up, which only
  // happens on page load — so success here reloads rather than trying to
  // splice the Letterboxd card together client-side.

  // ══ Instagram admin — poster crop ═══════════════════════════════════════
  // Adjust crop toggle/slider/save live outside the row's own <label> on
  // purpose (see css/v7.scss's .adm-crop-row comment) — nothing here can
  // accidentally flip the On the Carousel checkbox. object-position and
  // $vBias in
  // list/instagram.php share the same 0–100% top/bottom meaning, so the
  // live preview here matches what the saved PNG will actually crop to.

  function initPosterCrop() {
    $$('[data-crop-toggle]').forEach(function (btn) {
      var panel = btn.nextElementSibling;
      if (!panel) return;
      btn.addEventListener('click', function () {
        panel.classList.toggle('is-open');
      });
    });

    $$('[data-crop-slider]').forEach(function (slider) {
      var preview = slider.closest('[data-crop-panel]').querySelector('[data-crop-preview]');
      slider.addEventListener('input', function () {
        preview.style.backgroundPosition = '50% ' + slider.value + '%';
      });
    });

    $$('[data-crop-save]').forEach(function (btn) {
      var panel  = btn.closest('[data-crop-panel]');
      var slider = panel.querySelector('[data-crop-slider]');
      var status = panel.querySelector('[data-crop-status]');
      var form   = btn.closest('form');
      var csrf   = form ? form.querySelector('input[name="csrf"]') : null;

      var endpoint  = panel.getAttribute('data-crop-endpoint') || '/_admin/instagram_poster_crop.php';
      var episodeId = panel.getAttribute('data-episode-id');

      btn.addEventListener('click', function () {
        btn.disabled = true;
        status.textContent = 'Saving…';
        status.classList.add('is-visible');

        var body = {
          poster_url: btn.getAttribute('data-poster-url'),
          bias: (parseInt(slider.value, 10) / 100).toFixed(2),
          csrf: csrf ? csrf.value : ''
        };
        if (episodeId) body.episode_id = episodeId;

        post(endpoint, body).then(function (res) {
          btn.disabled = false;
          status.textContent = (res && res.ok) ? 'Saved' : 'Failed to save';
          setTimeout(function () { status.classList.remove('is-visible'); }, 1800);
        }).catch(function () {
          btn.disabled = false;
          status.textContent = 'Failed to save';
        });
      });
    });
  }

  function initLetterboxdConnect() {
    var input = $('#lb-input'), save = $('#lb-save');
    if (!input || !save) return;

    save.addEventListener('click', function () {
      var value = input.value.trim();
      if (!value) return;
      save.disabled = true;
      var label = save.textContent;
      save.textContent = '…';

      post('/dashboard/signup.php?action=update_lb', { lb: value })
        .then(function (res) {
          if (res && res.success) location.reload();
          else { save.disabled = false; save.textContent = label; }
        })
        .catch(function () { save.disabled = false; save.textContent = label; });
    });
  }

  // ══ Directory ════════════════════════════════════════════════════════════
  // Everyone is on the page already; this only hides and shows them.

  function initDirectory() {
    var box = $('#directory');
    if (!box) return;
    var q = $('#dir-search'), none = $('.dir__none', box), keptTab = $('#dir-kept');
    var cards = $$('.who', box).map(function (c) { return { el: c, find: fold(c.getAttribute('data-find')) }; });
    var tabs = $$('[data-role]', box), kinds = $$('[data-under]', box);
    var role = new URLSearchParams(location.search).get('role') || 'all';
    if (!tabs.some(function (t) { return t.getAttribute('data-role') === role && !t.hidden; })) role = 'all';

    function fold(s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9@.]+/g, ' ').trim(); }
    function tags(c) { return c.getAttribute('data-tags').split(' '); }
    function draw() {
      var words = fold(q.value).split(' '), shown = 0;
      cards.forEach(function (c) {
        var ok = (role === 'all' || tags(c.el).indexOf(role) !== -1) && words.every(function (w) { return c.find.indexOf(w) !== -1; });
        c.el.hidden = !ok;
        if (ok) shown++;
      });
      none.hidden = shown > 0;
      // The kinds of filmmaker show under Filmmaker, which stays lit while one is picked.
      var parent = null;
      kinds.forEach(function (k) {
        var on = k.getAttribute('data-under') === role || !!$('[data-role="' + role + '"]', k);
        k.hidden = !on;
        if (on) parent = k.getAttribute('data-under');
      });
      tabs.forEach(function (t) { var r = t.getAttribute('data-role'); t.setAttribute('aria-pressed', r === role || r === parent ? 'true' : 'false'); });
    }
    function pick(r) {
      role = r;
      history.replaceState(null, '', location.pathname + (r === 'all' ? '' : '?role=' + r));   // so Back from a profile finds it as it was
      draw();
    }
    q.addEventListener('input', draw);
    tabs.forEach(function (t) { t.addEventListener('click', function () {
      var r = t.getAttribute('data-role');
      pick(r === role && t.closest('[data-under]') ? t.closest('[data-under]').getAttribute('data-under') : r);   // a kind, pressed again, lets go
    }); });
    $('#dir-clear').addEventListener('click', function () { q.value = ''; pick('all'); q.focus(); });

    // Whose list it goes on comes from the session, so only their id is sent.
    $$('[data-save]', box).forEach(function (b) {
      b.addEventListener('click', function () {
        var on = b.getAttribute('aria-pressed') !== 'true', card = b.closest('.who');
        b.disabled = true;
        post('/function.php?action=' + (on ? 'addto' : 'removefrom'), { uid: b.getAttribute('data-save') }).then(function (r) {
          if (!r || !r.ok) return;
          b.setAttribute('aria-pressed', on); b.title = on ? 'Saved' : 'Save';
          card.setAttribute('data-tags', tags(card).filter(function (t) { return t !== 'saved'; }).concat(on ? 'saved' : []).join(' '));
          var n = cards.filter(function (c) { return tags(c.el).indexOf('saved') !== -1; }).length;
          $('span', keptTab).textContent = n; keptTab.hidden = !n;
          if (role === 'saved') pick(n ? 'saved' : 'all');
        }).catch(function () {}).then(function () { b.disabled = false; });
      });
    });
    draw();
  }

  // ══ Hovercard ════════════════════════════════════════════════════════════
  // Wikipedia's page previews, generalised. Any element carrying data-hover
  // gets one; the JSON inside names six slots and the card lays out around
  // whichever are present, so it has no idea what a film is and the next
  // thing that wants a preview only has to emit the attribute.
  //
  // Desktop only, and not by choice of breakpoint — a preview that needs a
  // hover cannot be reached without a pointer, and on touch the same gesture
  // is a tap, which should follow the link.

  // One bucket at every score — RT's own tipped-over "spilled" variant for
  // low audience scores is deliberately left out.
  var POPCORN_SVG = '<svg viewBox="0 0 16 16" aria-hidden="true">'
                  + '<g fill="#FBE29A"><circle cx="4.6" cy="4.8" r="2.3"/><circle cx="8" cy="3.5" r="2.7"/><circle cx="11.4" cy="4.8" r="2.3"/></g>'
                  + '<path fill="#E5412E" d="M3 6.5h10l-1.3 8.5H4.3z"/>'
                  + '<path fill="none" stroke="#fff" stroke-width="1.2" d="M6.33 6.7 6.77 14.8M9.67 6.7 9.23 14.8"/></svg>';

  var HOVER_IN  = 420;   // dwell before showing — a glance passing over is not a request
  var HOVER_OUT = 160;   // grace on the way out, so the gap to the card is crossable

  function initHovercard() {
    if (!window.matchMedia || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

    var card = null, inT = null, outT = null, anchor = null;

    function build() {
      if (card) return card;
      card = document.createElement('div');
      card.className = 'hovercard';
      card.addEventListener('mouseenter', function () { clearTimeout(outT); });
      card.addEventListener('mouseleave', leave);
      document.body.appendChild(card);
      return card;
    }

    function paint(d) {
      var h = '';
      // Poster on top, the ratings under it in two columns — icon, then
      // value — so rows line up however wide each icon is. The left column is
      // as wide as the widest icon (the IMDb chip); the bucket centres in it.
      var side = '';
      if (d.img) side += '<span class="hovercard__art"><img src="' + esc(d.img) + '" alt="" /></span>';
      var scores = '';
      var rt = parseInt(d.rt, 10);
      if (rt >= 0 && rt <= 100) {
        scores += '<span class="hovercard__ico" title="Rotten Tomatoes audience score">' + POPCORN_SVG + '</span>'
                + '<span class="hovercard__val" title="Rotten Tomatoes audience score">' + rt + '%</span>';
      }
      var imdb = parseFloat(d.imdb);
      if (imdb >= 0 && imdb <= 10) {
        scores += '<span class="hovercard__ico" title="IMDb rating"><b class="hovercard__mark">IMDb</b></span>'
                + '<span class="hovercard__val" title="IMDb rating">' + imdb.toFixed(1) + '</span>';
      }
      if (scores) side += '<span class="hovercard__scores">' + scores + '</span>';
      if (side) h += '<span class="hovercard__side">' + side + '</span>';
      h += '<span class="hovercard__in">';
      if (d.title) h += '<span class="hovercard__title">' + esc(d.title) + '</span>';
      if (d.meta)  h += '<span class="hovercard__meta">'  + esc(d.meta)  + '</span>';
      if (d.sub)   h += '<span class="hovercard__sub">'   + esc(d.sub)   + '</span>';
      if (d.body)  h += '<span class="hovercard__body">'  + esc(d.body)  + '</span>';

      var href = safeHref(d.link && d.link.href);
      if (d.foot || href) {
        h += '<span class="hovercard__foot">';
        h += '<span>' + esc(d.foot || '') + '</span>';
        if (href) {
          h += '<a class="hovercard__link" href="' + esc(href) + '" target="_blank" rel="noopener">'
             + esc((d.link.label || 'More')) + ' <i class="fa-solid fa-arrow-up-right-from-square"></i></a>';
        }
        h += '</span>';
      }
      h += '</span>';
      card.innerHTML = h;
    }

    // This slot becomes an href in markup we build ourselves, so it is the one
    // field that has to be more than escaped — anything that is not plainly
    // http(s) is dropped rather than rendered.
    function safeHref(u) {
      if (typeof u !== 'string') return null;
      return /^https?:\/\//i.test(u.trim()) ? u.trim() : null;
    }

    // Below the anchor and left-aligned by default, flipping on whichever axis
    // runs out of room. Measured after paint, since the height depends on how
    // much plot there is.
    function place(el) {
      var r  = el.getBoundingClientRect();
      var cw = card.offsetWidth, ch = card.offsetHeight;
      var pad = 10;

      var left = r.left;
      if (left + cw > window.innerWidth - pad) left = r.right - cw;
      if (left < pad) left = pad;

      var top = r.bottom + 8;
      if (top + ch > window.innerHeight - pad) {
        var above = r.top - ch - 8;
        top = above >= pad ? above : Math.max(pad, window.innerHeight - ch - pad);
      }

      card.style.left = Math.round(left + window.scrollX) + 'px';
      card.style.top  = Math.round(top  + window.scrollY) + 'px';
    }

    function show(el) {
      var raw = el.getAttribute('data-hover');
      if (!raw) return;
      var d;
      try { d = JSON.parse(raw); } catch (e) { return; }

      anchor = el;
      build();
      paint(d);
      card.classList.add('is-measuring');   // laid out but not yet visible
      place(el);
      card.classList.remove('is-measuring');
      card.classList.add('is-on');
    }

    function hide() {
      if (card) { card.classList.remove('is-on'); card.innerHTML = ''; }
      anchor = null;
    }

    function leave() {
      clearTimeout(inT);
      outT = setTimeout(hide, HOVER_OUT);
    }

    document.addEventListener('mouseover', function (e) {
      var el = e.target.closest ? e.target.closest('[data-hover]') : null;
      if (!el || el === anchor) return;
      clearTimeout(inT); clearTimeout(outT);
      inT = setTimeout(function () { show(el); }, HOVER_IN);
    });

    document.addEventListener('mouseout', function (e) {
      var el = e.target.closest ? e.target.closest('[data-hover]') : null;
      if (!el) return;
      // Moving between children of the same anchor is not leaving it.
      if (e.relatedTarget && el.contains(e.relatedTarget)) return;
      if (e.relatedTarget && card && card.contains(e.relatedTarget)) return;
      leave();
    });

    // A card pinned to an element that has moved is worse than no card.
    window.addEventListener('scroll', function () { clearTimeout(inT); hide(); }, true);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { clearTimeout(inT); hide(); } });
    // A click anywhere dismisses — except inside the card, which now holds a
    // link. Tearing that out from under the cursor mid-click is both hostile
    // and a race with the navigation it was supposed to start.
    document.addEventListener('click', function (e) {
      if (card && card.contains(e.target)) return;
      clearTimeout(inT); hide();
    });
  }

  // ══ Film Forecast — generation progress ═════════════════════════════════
  // Polls while a background ffmpeg run is in flight (see
  // _admin/forecast_generate.php / bin/forecast-generate.php). A full page
  // reload once status leaves "running" is deliberate — this admin has no
  // client framework, every other action here already re-renders server-
  // side, and the finished view (video player, or the error banner) is
  // already what a fresh load of forecast_episode.php produces.
  // One poll loop per progress bar on the page — the workshop page can now
  // show up to three at once (the real video, the panel package, the
  // waveform clip), each on its own progress file (see
  // forecast_progress_path()'s $kind in list/forecast.php), so this can no
  // longer assume there's only one. data-progress-kind is read off each
  // bar (defaulting to 'video', the original single-bar behavior); its
  // label is always the immediately preceding sibling, true for all three
  // sections' markup.
  // Plain fetch() can't report upload progress (only download/response
  // streaming), so this is the one Forecast upload driven by
  // XMLHttpRequest instead of the post() helper everything else here
  // uses — xhr.upload's own progress event is what drives the bar.
  function initForecastVideoUpload() {
    var wrap = $('[data-forecast-video-upload]');
    if (!wrap) return;
    var input    = wrap.querySelector('[data-video-upload-input]');
    var button   = wrap.querySelector('[data-video-upload-btn]');
    var progress = wrap.querySelector('[data-video-upload-progress]');
    var status   = wrap.querySelector('[data-video-upload-status]');
    var episodeId = wrap.getAttribute('data-episode-id');
    var csrf      = wrap.getAttribute('data-csrf');

    input.addEventListener('change', function () {
      var file = input.files[0];
      button.disabled = !file;
      status.textContent = file ? file.name + ' (' + (file.size / 1048576).toFixed(1) + ' MB)' : '';
    });

    button.addEventListener('click', function () {
      var file = input.files[0];
      if (!file) return;

      button.disabled = true;
      input.disabled = true;
      progress.hidden = false;
      progress.value = 0;
      status.textContent = 'Uploading… 0%';

      var xhr = new XMLHttpRequest();
      xhr.open('POST', '/_admin/forecast_video_upload.php');

      xhr.upload.addEventListener('progress', function (e) {
        if (!e.lengthComputable) return;
        var pct = Math.round((e.loaded / e.total) * 100);
        progress.value = pct;
        status.textContent = 'Uploading… ' + pct + '%';
      });

      function fail(msg) {
        status.textContent = msg;
        button.disabled = false;
        input.disabled = false;
        progress.hidden = true;
      }

      xhr.addEventListener('load', function () {
        var data = null;
        try { data = JSON.parse(xhr.responseText); } catch (err) {}
        if (xhr.status === 200 && data && data.ok) {
          status.textContent = 'Uploaded — reloading…';
          location.reload();
        } else {
          fail((data && data.error) ? data.error : 'Upload failed.');
        }
      });
      xhr.addEventListener('error', function () { fail('Upload failed.'); });

      var formData = new FormData();
      formData.append('episode_id', episodeId);
      formData.append('csrf', csrf);
      formData.append('video_file', file);
      xhr.send(formData);
    });
  }

  function initForecastProgress() {
    $$('[data-forecast-progress]').forEach(function (bar) {
      var kind = bar.getAttribute('data-progress-kind') || 'video';
      var label = bar.previousElementSibling;
      var episodeId = bar.getAttribute('data-episode-id');

      var timer = setInterval(function () {
        fetch('/_admin/forecast_progress.php?id=' + encodeURIComponent(episodeId) + '&kind=' + encodeURIComponent(kind), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data.status === 'running') {
              var pct = data.percent || 0;
              bar.value = pct;
              if (label) label.textContent = 'Generating… ' + pct + '%';
            } else {
              clearInterval(timer);
              location.reload();
            }
          })
          .catch(function () {});
      }, 2000);
    });
  }

  // ══ Film Forecast — chapter timeline ════════════════════════════════════
  // A waveform (decoded client-side from the episode's own audio — no
  // server rendering involved) with a bank of every selected film plus
  // all 7 days, dragged from there onto the waveform to place a marker —
  // days are "main chapters," films nest under whichever day they land
  // near (implicit from ordering, not an explicit link — same as how the
  // server's own default spread works), and either can be used more than
  // once. Dragging (both from the bank and repositioning an
  // already-placed marker) is pure client-side state until "Save
  // chapters" posts it; the storyboard preview above follows whichever
  // marker is being dragged so a placement can be sanity-checked without
  // a real ~15-20 minute video render.
  function initForecastTimeline() {
    var section = $('[data-forecast-timeline]');
    if (!section) return;

    var audioUrl   = section.getAttribute('data-audio-url');
    var duration   = parseFloat(section.getAttribute('data-duration')) || 0;
    var episodeId  = section.getAttribute('data-episode-id');
    var csrf       = section.getAttribute('data-csrf');
    var introImage = section.getAttribute('data-intro-image');
    var preshowImage   = section.getAttribute('data-preshow-image');
    var preshowSeconds = parseFloat(section.getAttribute('data-preshow-seconds')) || 0;

    var dataEl = $('[data-forecast-chapters-data]');
    var initial = { chapters: [], segmentImages: {}, wrapupStart: null };
    try { initial = JSON.parse(dataEl.textContent); } catch (e) {}
    var segmentImages = initial.segmentImages || {};
    var wrapupStart = initial.wrapupStart;
    var chapters = (initial.chapters || []).map(function (c) {
      return { type: c.type, film: c.film || null, day: c.day || null, start: c.start, title: c.title };
    });

    var canvas       = section.querySelector('[data-forecast-waveform-canvas]');
    var waveformWrap = section.querySelector('[data-forecast-waveform-wrap]');
    var markersWrap  = section.querySelector('[data-forecast-markers]');
    var audioEl      = section.querySelector('[data-forecast-audio-player]');
    var storyboardImg = $('[data-forecast-storyboard-img]');
    var saveBtn      = section.querySelector('[data-forecast-chapters-save]');
    var dirtyChip    = section.querySelector('[data-forecast-timeline-dirty]');
    var statusEl     = section.querySelector('[data-forecast-chapters-status]');
    var generateForm = $('[data-forecast-generate-form]');
    var bank         = section.querySelector('[data-forecast-bank]');

    var zoomOutBtn   = section.querySelector('[data-zoom-out]');
    var zoomInBtn    = section.querySelector('[data-zoom-in]');
    var zoomLabel    = section.querySelector('[data-zoom-label]');
    var panLeftBtn   = section.querySelector('[data-zoom-pan-left]');
    var panRightBtn  = section.querySelector('[data-zoom-pan-right]');
    var zoomResetBtn = section.querySelector('[data-zoom-reset]');

    // Which marker was last clicked — kept across layoutMarkers()
    // rebuilds (a fresh DOM tree every time, so a class alone wouldn't
    // survive one) so a marker stays raised above its neighbors until
    // another one is picked, not just for the moment it's clicked.
    var selectedKey = null;

    // The zoomed-in window onto the episode, in seconds — [0, duration]
    // at 1×. Every place that used to read raw x/width against duration
    // now goes through timeToPct()/pctToTime() instead, so a marker
    // drag, a canvas click-scrub, and a bank-item drop all resolve to
    // the right absolute time regardless of how far zoomed in they are.
    var ZOOM_LEVELS = [1, 2, 4, 8];
    var zoomLevel = 1;
    var viewStart = 0;
    var viewDuration = duration;

    function timeToPct(t) {
      return viewDuration > 0 ? Math.max(0, Math.min(1, (t - viewStart) / viewDuration)) : 0;
    }
    function pctToTime(pct) {
      return viewStart + pct * viewDuration;
    }
    function inView(t) {
      return t >= viewStart - 0.001 && t <= viewStart + viewDuration + 0.001;
    }

    // Re-renders everything that depends on the current view — called
    // after any zoom or pan change, same set of updates a fresh load
    // already does once. cachedPeaks may still be null this early (the
    // waveform's audio fetch/decode is async) — loadWaveform()'s own
    // eventual draw call picks up whatever view is current by then, so
    // there's nothing to redraw yet if it hasn't landed.
    function refreshView() {
      layoutMarkers();
      if (audioEl) updatePlayhead(audioEl.currentTime);
      if (cachedPeaks) drawWaveform(cachedPeaks);
      updateZoomUI();
    }

    function setView(newZoomLevel, centerTime) {
      zoomLevel = newZoomLevel;
      viewDuration = duration / zoomLevel;
      viewStart = Math.max(0, Math.min(duration - viewDuration, centerTime - viewDuration / 2));
      refreshView();
    }

    function panBy(deltaSeconds) {
      viewStart = Math.max(0, Math.min(duration - viewDuration, viewStart + deltaSeconds));
      refreshView();
    }

    function updateZoomUI() {
      if (zoomLabel) zoomLabel.textContent = zoomLevel + '×';
      var atMin = zoomLevel <= ZOOM_LEVELS[0];
      var atMax = zoomLevel >= ZOOM_LEVELS[ZOOM_LEVELS.length - 1];
      if (zoomOutBtn) zoomOutBtn.disabled = atMin;
      if (zoomInBtn) zoomInBtn.disabled = atMax;
      var zoomed = zoomLevel > 1;
      if (panLeftBtn) { panLeftBtn.hidden = !zoomed; panLeftBtn.disabled = viewStart <= 0; }
      if (panRightBtn) { panRightBtn.hidden = !zoomed; panRightBtn.disabled = viewStart + viewDuration >= duration - 0.001; }
      if (zoomResetBtn) zoomResetBtn.hidden = !zoomed;
    }

    if (zoomOutBtn) {
      zoomOutBtn.addEventListener('click', function () {
        var idx = ZOOM_LEVELS.indexOf(zoomLevel);
        if (idx > 0) setView(ZOOM_LEVELS[idx - 1], viewStart + viewDuration / 2);
      });
    }
    if (zoomInBtn) {
      zoomInBtn.addEventListener('click', function () {
        var idx = ZOOM_LEVELS.indexOf(zoomLevel);
        // Centers on the playhead, not the current view — zooming in is
        // almost always "let me fine-tune near where I just was," and
        // audioEl.currentTime is exactly that; zooming back out instead
        // expands around whatever's already on screen.
        if (idx < ZOOM_LEVELS.length - 1) setView(ZOOM_LEVELS[idx + 1], audioEl ? audioEl.currentTime : (viewStart + viewDuration / 2));
      });
    }
    if (zoomResetBtn) {
      zoomResetBtn.addEventListener('click', function () { setView(1, 0); });
    }
    if (panLeftBtn) {
      panLeftBtn.addEventListener('click', function () { panBy(-viewDuration * 0.5); });
    }
    if (panRightBtn) {
      panRightBtn.addEventListener('click', function () { panBy(viewDuration * 0.5); });
    }

    function chapterKey(c) { return c.type + '|' + (c.type === 'day' ? c.day : c.film); }

    var snapshot = function () {
      return JSON.stringify(chapters.map(function (c) { return [chapterKey(c), c.start]; }));
    };
    var savedSnapshot = snapshot();

    function markDirty() {
      var dirty = snapshot() !== savedSnapshot;
      if (saveBtn) saveBtn.disabled = !dirty;
      if (dirtyChip) dirtyChip.hidden = !dirty;
    }

    function formatTime(s) {
      s = Math.max(0, Math.round(s));
      var m = Math.floor(s / 60), sec = s % 60;
      return m + ':' + (sec < 10 ? '0' : '') + sec;
    }

    // The entry that's "active" at a given moment — the last one whose
    // start is at or before it, day or film whichever is more recent —
    // same rule the video itself uses to decide which card is on screen.
    function activeChapterAt(time) {
      var active = null;
      chapters.forEach(function (c) {
        if (c.start <= time && (!active || c.start > active.start)) active = c;
      });
      return active;
    }

    function updateStoryboard(time) {
      if (!storyboardImg) return;
      var url;
      if (time < preshowSeconds) {
        url = preshowImage;
      } else {
        var active = activeChapterAt(time);
        url = active ? segmentImages[chapterKey(active)] : introImage;
      }
      if (url && storyboardImg.getAttribute('src') !== url) storyboardImg.setAttribute('src', url);
    }

    // How many times each bank item is currently placed — shown as a
    // small badge on the bank item itself so "already used" is visible
    // at a glance without having to scan the whole waveform.
    function updateBankBadges() {
      if (!bank) return;
      var counts = {};
      chapters.forEach(function (c) {
        var k = chapterKey(c);
        counts[k] = (counts[k] || 0) + 1;
      });
      $$('[data-bank-item]', bank).forEach(function (item) {
        var k = item.getAttribute('data-type') + '|' + item.getAttribute('data-key');
        var badge = item.querySelector('[data-bank-badge]');
        if (!badge) return;
        var n = counts[k] || 0;
        badge.textContent = n;
        badge.hidden = n === 0;
      });
    }

    function bindDrag(el, chapter, timeEl) {
      function move(e) {
        var rect = markersWrap.getBoundingClientRect();
        var x = Math.max(0, Math.min(rect.width, e.clientX - rect.left));
        var pct = rect.width > 0 ? x / rect.width : 0;
        // pctToTime(), not pct*duration — the same pixel of drag distance
        // covers far less time once zoomed in, which is the entire point;
        // at 1× (the default) viewDuration === duration and this is
        // identical to before.
        chapter.start = Math.round(pctToTime(pct));
        el.style.left = (pct * 100) + '%';
        timeEl.textContent = formatTime(chapter.start);
        updateStoryboard(chapter.start);
      }
      el.addEventListener('pointerdown', function (e) {
        if (e.target.closest('[data-marker-remove]')) return;
        el.setPointerCapture(e.pointerId);
        el.classList.add('is-dragging');
        move(e);
      });
      el.addEventListener('pointermove', function (e) {
        if (el.classList.contains('is-dragging')) move(e);
      });
      ['pointerup', 'pointercancel'].forEach(function (evt) {
        el.addEventListener(evt, function () {
          el.classList.remove('is-dragging');
          markDirty();
        });
      });
    }

    // One marker element, shared by the draggable day/film markers and
    // the fixed intro/wrap-up bookends — same visual pieces (label,
    // handle, time) either way. A removable marker (anything but a fixed
    // bookend — pass its chapters[] object as $chapter) also gets a
    // small × that pulls it out of chapters[] entirely, distinct from
    // bindDrag()'s own reposition-in-place drag.
    function buildMarker(start, title, extraClass, chapter) {
      var pct = timeToPct(start) * 100;

      var el = document.createElement('div');
      el.className = 'fc-marker' + (extraClass ? ' ' + extraClass : '');
      if (chapter && selectedKey === chapterKey(chapter)) el.className += ' is-selected';
      el.style.left = pct + '%';

      var label = document.createElement('div');
      label.className = 'fc-marker__label';
      var labelText = document.createElement('span');
      labelText.className = 'fc-marker__label-text';
      labelText.textContent = title;
      label.appendChild(labelText);
      el.appendChild(label);

      if (chapter) {
        // Raises this marker (and its label) above every other one —
        // see .fc-marker.is-selected in css/v7.scss — so a marker sitting
        // close in time to others, with its label otherwise buried under
        // theirs, stays visible and its own remove button reachable once
        // it's the one you actually clicked.
        el.addEventListener('pointerdown', function () {
          selectedKey = chapterKey(chapter);
          $$('.fc-marker.is-selected', markersWrap).forEach(function (m) { m.classList.remove('is-selected'); });
          el.classList.add('is-selected');
        });

        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'fc-marker__remove';
        remove.setAttribute('data-marker-remove', '');
        remove.textContent = '×';
        remove.addEventListener('click', function (e) {
          e.stopPropagation();
          var idx = chapters.indexOf(chapter);
          if (idx !== -1) chapters.splice(idx, 1);
          layoutMarkers();
          markDirty();
        });
        label.appendChild(remove);
      }

      var handle = document.createElement('div');
      handle.className = 'fc-marker__handle';
      el.appendChild(handle);

      var timeEl = document.createElement('div');
      timeEl.className = 'fc-marker__time';
      timeEl.textContent = formatTime(start);
      el.appendChild(timeEl);

      return { el: el, timeEl: timeEl };
    }

    function layoutMarkers() {
      markersWrap.innerHTML = '';

      // The preshow and intro are both fixed bookends — never draggable,
      // never removable, never saved (they're not real timeline entries
      // at all). The preshow always runs first, then the intro takes
      // over once it ends. Skipped (like any marker) once zoomed to a
      // window that doesn't include them — nothing useful to show at a
      // position off the visible waveform.
      if (inView(0)) markersWrap.appendChild(buildMarker(0, 'Preshow', 'fc-marker--fixed').el);
      if (inView(preshowSeconds)) markersWrap.appendChild(buildMarker(preshowSeconds, 'Intro', 'fc-marker--fixed').el);

      chapters.forEach(function (c) {
        if (!inView(c.start)) return;
        var m = buildMarker(c.start, c.title, c.type === 'day' ? 'fc-marker--day' : '', c);
        bindDrag(m.el, c, m.timeEl);
        markersWrap.appendChild(m.el);
      });

      if (wrapupStart !== null && wrapupStart !== undefined && inView(wrapupStart)) {
        markersWrap.appendChild(buildMarker(wrapupStart, 'Wrap-up', 'fc-marker--fixed').el);
      }

      updateBankBadges();
    }

    // Drag a bank item onto the waveform to place a new marker — the
    // bank item itself is never consumed (anything can be used more than
    // once), just a floating ghost that follows the pointer and, on
    // release over the waveform, becomes a new chapters[] entry at that
    // position. Pointer events throughout (not native HTML5 drag/drop),
    // same technique bindDrag() already uses and for the same reason —
    // better touch support, one consistent technique for every drag
    // here.
    function bindBankDrag(item) {
      var type  = item.getAttribute('data-type');
      var key   = item.getAttribute('data-key');
      var title = item.querySelector('.fc-bank-item__title').textContent;
      var thumbSrc = item.querySelector('img').getAttribute('src');

      item.addEventListener('pointerdown', function (e) {
        // An extra film's own remove button sits inside this same
        // draggable item — without this it'd both submit the remove
        // and start a drag-ghost, same reasoning bindDrag() already
        // guards against for a marker's own [data-marker-remove].
        if (e.target.closest('[data-extra-film-remove]')) return;
        item.setPointerCapture(e.pointerId);

        var ghost = document.createElement('div');
        ghost.className = 'fc-drag-ghost';
        var img = document.createElement('img');
        img.src = thumbSrc;
        ghost.appendChild(img);
        var label = document.createElement('span');
        label.textContent = title;
        ghost.appendChild(label);
        document.body.appendChild(ghost);

        function positionGhost(ev) {
          ghost.style.left = ev.clientX + 'px';
          ghost.style.top = ev.clientY + 'px';
        }
        positionGhost(e);

        function overWaveform(ev) {
          var rect = markersWrap.getBoundingClientRect();
          return ev.clientX >= rect.left && ev.clientX <= rect.right
            && ev.clientY >= rect.top - 40 && ev.clientY <= rect.bottom + 40;
        }

        function move(ev) {
          positionGhost(ev);
          waveformWrap.classList.toggle('is-drop-target', overWaveform(ev));
        }
        item.addEventListener('pointermove', move);

        function finish(ev) {
          item.removeEventListener('pointermove', move);
          item.removeEventListener('pointerup', finish);
          item.removeEventListener('pointercancel', cancel);
          waveformWrap.classList.remove('is-drop-target');
          ghost.remove();

          if (overWaveform(ev) && duration > 0) {
            var rect = markersWrap.getBoundingClientRect();
            var x = Math.max(0, Math.min(rect.width, ev.clientX - rect.left));
            var pct = rect.width > 0 ? x / rect.width : 0;
            var start = Math.round(pctToTime(pct));
            chapters.push(type === 'day'
              ? { type: 'day', film: null, day: key, start: start, title: title }
              : { type: 'film', film: key, day: null, start: start, title: title });
            layoutMarkers();
            updateStoryboard(start);
            markDirty();
          }
        }
        function cancel() { finish({ clientX: -1, clientY: -1 }); }

        item.addEventListener('pointerup', finish);
        item.addEventListener('pointercancel', cancel);
      });
    }

    if (bank) {
      $$('[data-bank-item]', bank).forEach(bindBankDrag);
    }

    // "Add a film not in this week's lineup" — search-as-you-type
    // against TMDB, each result its own one-click add. A real POST +
    // page reload, not fetch()+inject: adding needs the new film's own
    // storyboard thumbnail rendered server-side (GD, not something to
    // duplicate in JS), so there's no way to show it correctly without
    // that reload anyway — see forecast_add_extra_film.php.
    var filmSearchInput = section.querySelector('[data-film-search-input]');
    var filmSearchResults = section.querySelector('[data-film-search-results]');
    if (filmSearchInput && filmSearchResults) {
      var searchTimer = null;
      filmSearchInput.addEventListener('input', function () {
        var q = filmSearchInput.value.trim();
        clearTimeout(searchTimer);
        if (q.length < 2) {
          filmSearchResults.hidden = true;
          filmSearchResults.innerHTML = '';
          return;
        }
        searchTimer = setTimeout(function () {
          fetch('/_admin/forecast_tmdb_search.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
              var results = (data && data.ok && data.results) || [];
              filmSearchResults.innerHTML = '';
              results.forEach(function (r) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'fc-bank__search-result';
                var img = document.createElement('img');
                img.src = r.poster || '';
                img.alt = '';
                btn.appendChild(img);
                var label = document.createElement('span');
                label.textContent = r.title + (r.year ? ' (' + r.year + ')' : '');
                btn.appendChild(label);
                btn.addEventListener('click', function () {
                  var form = document.createElement('form');
                  form.method = 'post';
                  form.action = '/_admin/forecast_add_extra_film.php';
                  [['csrf', csrf], ['episode_id', episodeId], ['tmdb_id', r.id]].forEach(function (pair) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = pair[0];
                    input.value = pair[1];
                    form.appendChild(input);
                  });
                  document.body.appendChild(form);
                  form.submit();
                });
                filmSearchResults.appendChild(btn);
              });
              filmSearchResults.hidden = results.length === 0;
            })
            .catch(function () { filmSearchResults.hidden = true; });
        }, 300);
      });
      document.addEventListener('click', function (e) {
        if (!filmSearchResults.hidden && !e.target.closest('[data-forecast-film-search]')) {
          filmSearchResults.hidden = true;
        }
      });
    }

    // Removing an extra film is instant (fetch, not a reload) — nothing
    // to regenerate server-side the way adding one does, and a reload
    // would throw away any unsaved drag on the timeline. Strips its own
    // marker(s) from chapters[] too — forecast_remove_extra_film.php
    // only ever touches extra_films, not chapters, so the client has to.
    var extraFilmsRow = section.querySelector('[data-forecast-extra-films]');
    if (extraFilmsRow) {
      extraFilmsRow.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-extra-film-remove]');
        if (!btn) return;
        var item = btn.closest('[data-bank-item]');
        if (!item) return;
        var key = item.getAttribute('data-key');
        post('/_admin/forecast_remove_extra_film.php', { episode_id: episodeId, csrf: csrf, key: key })
          .then(function (res) {
            if (!res || !res.ok) return;
            item.remove();
            var changed = false;
            for (var i = chapters.length - 1; i >= 0; i--) {
              if (chapters[i].type === 'film' && chapters[i].film === key) {
                chapters.splice(i, 1);
                changed = true;
              }
            }
            if (changed) { layoutMarkers(); markDirty(); }
          });
      });
    }

    // A sibling of markersWrap, not a child of it — layoutMarkers()
    // rebuilds markersWrap's contents from scratch (innerHTML = ''), and
    // this needs to survive that.
    var playhead = null;
    if (waveformWrap && audioEl) {
      playhead = document.createElement('div');
      playhead.className = 'fc-playhead';
      var dot = document.createElement('div');
      dot.className = 'fc-playhead__dot';
      playhead.appendChild(dot);
      waveformWrap.appendChild(playhead);
    }

    function updatePlayhead(time) {
      if (!playhead || duration <= 0) return;
      // Auto-follow: re-center the zoomed view around playback so it
      // never just plays off the edge and out of sight. The only ways
      // `time` lands outside the current view at all: playback simply
      // advancing past its right edge, or the native <audio> element's
      // own scrubber being dragged (its own control, not this canvas —
      // every drag/scrub/drop this file drives itself is already
      // derived from a position within the current view by
      // construction). Doesn't call refreshView() — that calls this
      // function, so inlines the same layout/redraw calls instead.
      if (zoomLevel > 1 && !inView(time)) {
        viewStart = Math.max(0, Math.min(duration - viewDuration, time - viewDuration / 2));
        layoutMarkers();
        if (cachedPeaks) drawWaveform(cachedPeaks);
        updateZoomUI();
      }
      var pct = timeToPct(time) * 100;
      playhead.style.left = pct + '%';
      playhead.classList.add('is-active');
      updateStoryboard(time);
    }

    if (audioEl) {
      var playheadRAF = null;
      function tickPlayhead() {
        updatePlayhead(audioEl.currentTime);
        playheadRAF = requestAnimationFrame(tickPlayhead);
      }
      audioEl.addEventListener('play', function () {
        if (playheadRAF === null) playheadRAF = requestAnimationFrame(tickPlayhead);
      });
      ['pause', 'ended'].forEach(function (evt) {
        audioEl.addEventListener(evt, function () {
          if (playheadRAF !== null) { cancelAnimationFrame(playheadRAF); playheadRAF = null; }
          updatePlayhead(audioEl.currentTime);
        });
      });
      // Covers a seek made while paused (dragging the native scrubber) —
      // the RAF loop above only runs during actual playback.
      audioEl.addEventListener('seeked', function () { updatePlayhead(audioEl.currentTime); });

      // Click-and-drag anywhere on the waveform to scrub playback — a
      // plain click (no movement) still just jumps there, same as
      // before. Markers sit in their own layer (markersWrap) above the
      // canvas and handle their own pointer events, so a drag starting
      // on one never reaches this listener; the playhead itself has
      // pointer-events:none (css/v7.scss) specifically so a drag
      // starting visually "on" it still lands here instead of needing
      // its own separate handler.
      var scrubbing = false;
      function seekFromEvent(e) {
        var rect = canvas.getBoundingClientRect();
        var pct = rect.width > 0 ? Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width)) : 0;
        audioEl.currentTime = pctToTime(pct);
        updatePlayhead(audioEl.currentTime);
      }
      canvas.addEventListener('pointerdown', function (e) {
        scrubbing = true;
        canvas.setPointerCapture(e.pointerId);
        seekFromEvent(e);
      });
      canvas.addEventListener('pointermove', function (e) {
        if (scrubbing) seekFromEvent(e);
      });
      ['pointerup', 'pointercancel'].forEach(function (evt) {
        canvas.addEventListener(evt, function () { scrubbing = false; });
      });
    }

    function drawWaveform(peaks) {
      var dpr = window.devicePixelRatio || 1;
      var rect = canvas.getBoundingClientRect();
      canvas.width = Math.max(1, Math.round(rect.width * dpr));
      canvas.height = Math.max(1, Math.round(rect.height * dpr));
      var ctx = canvas.getContext('2d');
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      ctx.clearRect(0, 0, rect.width, rect.height);

      // Zoomed in, only the slice of the (fixed-resolution, whole-
      // episode) peaks array the current view actually covers — same
      // data, just fewer/wider bars across the same canvas width, which
      // reads as "zoomed in" the same way a photo crop does.
      var visible = peaks;
      if (duration > 0 && viewDuration < duration) {
        var startIdx = Math.floor((viewStart / duration) * peaks.length);
        var endIdx = Math.ceil(((viewStart + viewDuration) / duration) * peaks.length);
        visible = peaks.slice(Math.max(0, startIdx), Math.min(peaks.length, Math.max(startIdx + 1, endIdx)));
      }

      var barW = rect.width / visible.length;
      var midY = rect.height / 2;
      ctx.fillStyle = '#C9C2B4';
      visible.forEach(function (p, i) {
        var h = Math.max(2, p * rect.height * 0.85);
        ctx.fillRect(i * barW, midY - h / 2, Math.max(1, barW - 1), h);
      });
    }

    var cachedPeaks = null;

    function loadWaveform() {
      if (cachedPeaks) { drawWaveform(cachedPeaks); return; }
      if (!audioUrl) return;
      var AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      fetch(audioUrl, { credentials: 'same-origin' })
        .then(function (r) { return r.arrayBuffer(); })
        .then(function (buf) { return new AudioCtx().decodeAudioData(buf); })
        .then(function (audioBuffer) {
          var raw = audioBuffer.getChannelData(0);
          var samples = 260;
          var blockSize = Math.max(1, Math.floor(raw.length / samples));
          var peaks = [];
          for (var i = 0; i < samples; i++) {
            var start = i * blockSize, sum = 0;
            for (var j = 0; j < blockSize; j++) sum += Math.abs(raw[start + j] || 0);
            peaks.push(sum / blockSize);
          }
          var max = Math.max.apply(null, peaks) || 1;
          cachedPeaks = peaks.map(function (p) { return p / max; });
          drawWaveform(cachedPeaks);
        })
        // Fetched and decoded once, cached for any later redraw (a
        // window resize shouldn't re-download and re-decode the whole
        // audio file just to redraw the same bars at a new canvas size).
        // Decoding can also fail outright (unsupported codec, browser
        // quirk) — markers and the storyboard preview work off duration
        // alone, so this is
        // a degraded-but-functional state, not something to surface as
        // an error.
        .catch(function () {});
    }

    function serializeChapters() {
      return JSON.stringify(chapters.map(function (c) {
        return { type: c.type, film: c.film, day: c.day, start: c.start };
      }));
    }

    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        saveBtn.disabled = true;
        if (statusEl) statusEl.textContent = 'Saving…';
        post('/_admin/forecast_chapters_save.php', {
          episode_id: episodeId,
          csrf: csrf,
          chapters: serializeChapters()
        }).then(function (res) {
          if (res && res.ok) {
            savedSnapshot = snapshot();
            if (statusEl) statusEl.textContent = 'Saved';
          } else if (statusEl) {
            statusEl.textContent = 'Failed to save';
          }
          markDirty();
          setTimeout(function () { if (statusEl) statusEl.textContent = ''; }, 1800);
        }).catch(function () {
          if (statusEl) statusEl.textContent = 'Failed to save';
          saveBtn.disabled = false;
        });
      });
    }

    // Generate always uses exactly what the timeline is currently
    // showing, saving it as part of launching — same reasoning the film
    // checklist's own Generate wiring already follows.
    if (generateForm) {
      generateForm.addEventListener('submit', function () {
        var input = generateForm.querySelector('[data-forecast-chapters-input]');
        if (input) {
          input.value = serializeChapters();
        }
      });
    }

    // A first pass, not a save — matches found in the transcript are
    // pushed into the same client-side chapters array a manual drag
    // would populate, so they show up as ordinary draggable/removable
    // markers and still need "Save chapters" before anything persists.
    var suggestBtn = section.querySelector('[data-forecast-suggest-chapters]');
    var suggestStatus = section.querySelector('[data-forecast-suggest-status]');
    if (suggestBtn) {
      suggestBtn.addEventListener('click', function () {
        suggestBtn.disabled = true;
        if (suggestStatus) suggestStatus.textContent = 'Looking…';
        fetch('/_admin/forecast_suggest_chapters.php?id=' + encodeURIComponent(episodeId), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            suggestBtn.disabled = false;
            if (!data.ok) {
              if (suggestStatus) suggestStatus.textContent = data.error || 'Could not suggest chapters.';
              return;
            }
            var existing = {};
            chapters.forEach(function (c) { if (c.type === 'film') existing[c.film] = true; });
            var added = 0;
            (data.suggestions || []).forEach(function (s) {
              if (existing[s.film]) return;
              chapters.push({ type: 'film', film: s.film, day: null, start: s.start, title: s.title });
              existing[s.film] = true;
              added++;
            });
            if (added) { layoutMarkers(); markDirty(); }
            if (suggestStatus) {
              suggestStatus.textContent = added
                ? 'Added ' + added + ' suggested marker' + (added === 1 ? '' : 's') + ' — review, then save.'
                : 'No new mentions found.';
            }
          })
          .catch(function () {
            suggestBtn.disabled = false;
            if (suggestStatus) suggestStatus.textContent = 'Request failed.';
          });
      });
    }

    layoutMarkers();
    updateStoryboard(0);
    updatePlayhead(0);
    loadWaveform();
    window.addEventListener('resize', function () { loadWaveform(); });
  }

  function boot() {
    initWelcome(); initTheme(); initThemeSwitcher(); initStackMenu(); initForecastCard(); initRail(); initList(); initFinder(); initProjector(); initReels(); initMap(); initGram(); initPanels(); initSpy(); initSubmit(); initClassForm(); initTell(); initFeatured(); initNews(); initSaved();
    initOverlays(); initComposer(); initNotes(); initTicket(); initJoin(); initFolds();
    initCopyLink(); initDirectory(); initTheatre(); initScreening();
    initHovercard(); initImageCycle(); initCustomSelect();
    initEdit(); initFaves(); initCopy(); initFilms(); initJobs(); initLeave(); initMark(); initResend(); initLetterboxdConnect(); initYouMenu();
    initRoles(); initPosterCrop(); initForecastVideoUpload(); initForecastProgress(); initForecastTimeline();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

})();
