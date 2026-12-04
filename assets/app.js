/* =====================================================================
 *  App shell: settings drawer, theme, music, toasts, confirm dialog,
 *  photo lightbox, menus and the tab navigation on the home page.
 * ===================================================================== */
(function () {
  'use strict';
  var A = window.APP || {};
  var root = document.documentElement;
  var store = {
    get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  };
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };

  /* ---------------- Toasts ---------------- */
  var stack = $('#toasts');
  function toast(msg, type, opts) {
    opts = opts || {};
    var t = document.createElement('div');
    t.className = 'toast toast-' + (type || 'success');
    var span = document.createElement('span'); span.textContent = msg; t.appendChild(span);
    if (opts.action) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'toast-action'; b.textContent = opts.action;
      b.addEventListener('click', function () { opts.onAction && opts.onAction(); hide(); });
      t.appendChild(b);
    }
    stack.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('is-in'); });
    var timer = setTimeout(hide, opts.duration || 3200);
    function hide() { clearTimeout(timer); t.classList.remove('is-in'); setTimeout(function () { t.remove(); }, 300); }
    return hide;
  }
  $$('.toast.is-flash').forEach(function (t, i) {
    setTimeout(function () { t.classList.add('is-in'); }, 80 + i * 120);
    setTimeout(function () { t.classList.remove('is-in'); setTimeout(function () { t.remove(); }, 300); }, 4000 + i * 300);
  });

  /* ---------------- API helper (adds CSRF token) ---------------- */
  function api(path, data) {
    var body = data instanceof FormData ? data : new URLSearchParams(data || {});
    if (!(data instanceof FormData)) body.append('csrf', A.csrf); else if (!body.has('csrf')) body.append('csrf', A.csrf);
    return fetch((A.base || '') + path, {
      method: 'POST', body: body, credentials: 'same-origin',
      headers: { 'X-CSRF-Token': A.csrf, 'Accept': 'application/json' }
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'Server error (' + r.status + ')' }; });
    }).catch(function () { return { ok: false, error: 'No connection. Please try again.' }; });
  }

  /* ---------------- Confirm dialog ---------------- */
  function confirmDialog(o) {
    o = o || {};
    var m = $('#confirmModal');
    $('#confirmTitle').textContent = o.title || 'Are you sure?';
    $('#confirmText').textContent = o.text || '';
    var yes = $('#confirmYes'), no = $('#confirmNo');
    yes.textContent = o.ok || 'Delete';
    yes.className = 'btn ' + (o.danger === false ? 'btn-accent' : 'btn-danger');
    m.hidden = false;
    requestAnimationFrame(function () { m.classList.add('is-open'); });
    yes.focus();
    return new Promise(function (resolve) {
      function done(v) {
        m.classList.remove('is-open');
        setTimeout(function () { m.hidden = true; }, 200);
        yes.onclick = no.onclick = m.onclick = null; document.removeEventListener('keydown', esc);
        resolve(v);
      }
      function esc(e) { if (e.key === 'Escape') done(false); }
      yes.onclick = function () { done(true); };
      no.onclick = function () { done(false); };
      m.onclick = function (e) { if (e.target === m) done(false); };
      document.addEventListener('keydown', esc);
    });
  }

  /* ---------------- Drawer ---------------- */
  var drawer = $('#drawer'), scrim = $('.drawer-scrim');
  function openDrawer() {
    if (!drawer) return;
    scrim.hidden = false; drawer.setAttribute('aria-hidden', 'false');
    requestAnimationFrame(function () { document.body.classList.add('drawer-open'); });
  }
  function closeDrawer() {
    if (!drawer) return;
    document.body.classList.remove('drawer-open'); drawer.setAttribute('aria-hidden', 'true');
    setTimeout(function () { scrim.hidden = true; }, 250);
  }
  $$('[data-open-drawer]').forEach(function (b) { b.addEventListener('click', openDrawer); });
  $$('[data-close-drawer]').forEach(function (b) { b.addEventListener('click', closeDrawer); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeDrawer(); });

  /* ---------------- Theme ---------------- */
  var setDark = $('#setDark');
  function applyDark(on) {
    root.classList.toggle('dark', on);
    if (setDark) setDark.checked = on;
    var meta = $('meta[name="theme-color"]'); if (meta) meta.content = on ? '#17121a' : getComputedStyle(root).getPropertyValue('--accent').trim() || '#e0457b';
  }
  applyDark(root.classList.contains('dark'));
  if (setDark) setDark.addEventListener('change', function () { applyDark(setDark.checked); store.set('theme', setDark.checked ? 'dark' : 'light'); });

  function applyAccent(key) {
    var hex = (A.accents || {})[key];
    if (!hex) { key = 'rose'; hex = (A.accents || {}).rose || '#e0457b'; }
    root.style.setProperty('--accent', hex);
    $$('.swatch').forEach(function (s) { var on = s.dataset.accent === key; s.classList.toggle('is-on', on); s.setAttribute('aria-checked', on); });
    applyDark(root.classList.contains('dark'));
  }
  applyAccent(store.get('accent') || 'rose');
  $$('.swatch').forEach(function (s) {
    s.addEventListener('click', function () { applyAccent(s.dataset.accent); store.set('accent', s.dataset.accent); });
  });

  /* ---------------- Soundtrack (continues across pages) ---------------- */
  var music = $('#bgMusic'), setMusic = $('#setMusic');
  function musicOn() { return store.get('musicOn') === '1'; }
  function playMusic() {
    if (!music) return;
    var t = parseFloat(store.get('musicTime') || '0');
    if (t && !music.currentTime) { try { music.currentTime = t; } catch (e) {} }
    var p = music.play();
    if (p && p.catch) p.catch(function () {
      // browsers block autoplay until the first tap — start then
      var once = function () { document.removeEventListener('pointerdown', once); if (musicOn()) music.play().catch(function () {}); };
      document.addEventListener('pointerdown', once);
    });
  }
  if (music) {
    if (setMusic) setMusic.checked = musicOn();
    if (musicOn()) { music.preload = 'auto'; playMusic(); }
    setInterval(function () { if (!music.paused) store.set('musicTime', String(music.currentTime)); }, 2000);
    window.addEventListener('pagehide', function () { if (!music.paused) store.set('musicTime', String(music.currentTime)); });
    if (setMusic) setMusic.addEventListener('change', function () {
      store.set('musicOn', setMusic.checked ? '1' : '0');
      if (setMusic.checked) playMusic(); else { music.pause(); }
    });
  }

  /* ---------------- Click sound (buttons & links only) ---------------- */
  var click = $('#clickSound'), setClick = $('#setClick');
  if (setClick) {
    setClick.checked = store.get('clickSound') === '1';
    setClick.addEventListener('change', function () { store.set('clickSound', setClick.checked ? '1' : '0'); if (click) click.preload = 'auto'; });
  }
  document.addEventListener('click', function (e) {
    if (!click || store.get('clickSound') !== '1') return;
    if (!e.target.closest('a,button,label,.swatch')) return;
    var c = click.cloneNode(); c.volume = 0.5; c.play().catch(function () {});
  });

  /* ---------------- Small dropdown menus ---------------- */
  document.addEventListener('click', function (e) {
    var trigger = e.target.closest('[data-menu]');
    $$('.menu-list').forEach(function (m) { if (!trigger || m !== trigger.nextElementSibling) m.hidden = true; });
    if (trigger) { var list = trigger.nextElementSibling; list.hidden = !list.hidden; }
  });

  /* ---------------- Show/hide password ---------------- */
  $$('.pw-toggle').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = b.parentElement.querySelector('input');
      var show = i.type === 'password'; i.type = show ? 'text' : 'password';
      b.innerHTML = show ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
      b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });

  /* =====================================================================
   *  Lightbox: Lightbox.open([{src, fav:{path, on}}], index, {onFav})
   * ===================================================================== */
  var Lightbox = (function () {
    var delBtn = $('#lbDel'), box = $('#lightbox'), img = $('#lbImg'), count = $('#lbCount'), favBtn = $('#lbFav'), dl = $('#lbDownload');
    var list = [], idx = 0, opts = {}, lastFocus = null, touchX = null, touchY = null;

    function show(i) {
      if (!list.length) return;
      idx = (i + list.length) % list.length;
      var it = list[idx];
      img.classList.add('is-loading');
      img.onload = function () { img.classList.remove('is-loading'); };
      img.src = it.src;
      dl.href = it.src;
      dl.setAttribute('download', decodeURIComponent(it.src.split('/').pop().split('?')[0]));
      count.textContent = list.length > 1 ? (idx + 1) + ' / ' + list.length : '';
      $('#lbPrev').hidden = $('#lbNext').hidden = list.length < 2;
      favBtn.hidden = !it.fav || !A.loggedIn;
      delBtn.hidden = !(opts.onDelete && A.isAdmin);
      if (it.fav) setFav(it.fav.on);
      [1, -1].forEach(function (d) { var n = list[(idx + d + list.length) % list.length]; if (n) { var p = new Image(); p.src = n.src; } });
    }
    function setFav(on) {
      favBtn.classList.toggle('is-on', !!on);
      favBtn.innerHTML = on ? '<i class="fa-solid fa-heart"></i>' : '<i class="fa-regular fa-heart"></i>';
      favBtn.setAttribute('aria-label', on ? 'Remove from favorites' : 'Add to favorites');
    }
    function open(items, i, o) {
      list = items; opts = o || {}; lastFocus = document.activeElement;
      box.hidden = false; document.body.classList.add('no-scroll');
      requestAnimationFrame(function () { box.classList.add('is-open'); });
      show(i || 0);
      $('#lbClose').focus();
    }
    function close() {
      box.classList.remove('is-open'); document.body.classList.remove('no-scroll');
      setTimeout(function () { box.hidden = true; img.removeAttribute('src'); }, 200);
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    $('#lbClose').addEventListener('click', close);
    $('#lbPrev').addEventListener('click', function () { show(idx - 1); });
    $('#lbNext').addEventListener('click', function () { show(idx + 1); });
    box.addEventListener('click', function (e) { if (e.target === box || e.target.id === 'lbStage') close(); });
    favBtn.addEventListener('click', function () {
      var it = list[idx]; if (!it || !it.fav || !opts.onFav) return;
      opts.onFav(it, idx).then(function (on) { if (typeof on === 'boolean') { it.fav.on = on; setFav(on); } });
    });
    delBtn.addEventListener('click', function () {
      var it = list[idx]; if (!it || !opts.onDelete) return;
      opts.onDelete(it, idx).then(function (gone) {
        if (!gone) return;
        list.splice(idx, 1);
        if (!list.length) close(); else show(Math.min(idx, list.length - 1));
      });
    });
    document.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      if (e.key === 'Escape') close();
      else if (e.key === 'ArrowLeft') show(idx - 1);
      else if (e.key === 'ArrowRight') show(idx + 1);
    });
    box.addEventListener('touchstart', function (e) { touchX = e.touches[0].clientX; touchY = e.touches[0].clientY; }, { passive: true });
    box.addEventListener('touchend', function (e) {
      if (touchX === null) return;
      var dx = e.changedTouches[0].clientX - touchX, dy = e.changedTouches[0].clientY - touchY;
      if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) show(idx + (dx < 0 ? 1 : -1));
      else if (dy > 90 && Math.abs(dy) > Math.abs(dx)) close();          // swipe down to close
      touchX = null;
    });
    return { open: open, close: close, setFav: setFav, current: function () { return list[idx]; } };
  })();

  /* Any [data-lightbox-src] opens the viewer; siblings in the same group become a slideshow */
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-lightbox-src]');
    if (!t) return;
    e.preventDefault();
    var group = t.closest('[data-lightbox-group]');
    var nodes = group ? $$('[data-lightbox-src]', group) : [t];
    Lightbox.open(nodes.map(function (n) { return { src: n.getAttribute('data-lightbox-src') }; }), nodes.indexOf(t));
  });

  /* =====================================================================
   *  Tabs on the home page (#home, #feed, #gallery, #videos, #quiz)
   * ===================================================================== */
  var panels = $$('[data-panel]');
  function setActiveNav(name) {
    $$('[data-tab]').forEach(function (a) { a.classList.toggle('is-active', a.dataset.tab === name); });
  }
  function showTab(name, push) {
    var panel = panels.filter(function (p) { return p.dataset.panel === name; })[0];
    if (!panel) return false;
    panels.forEach(function (p) { var on = p === panel; p.hidden = !on; p.classList.toggle('is-active', on); });
    setActiveNav(name);
    if (push) history.pushState({ tab: name }, '', '#' + name);
    window.scrollTo({ top: 0, behavior: 'instant' in window ? 'instant' : 'auto' });
    document.dispatchEvent(new CustomEvent('tabchange', { detail: name }));
    return true;
  }
  if (panels.length) {
    document.addEventListener('click', function (e) {
      var a = e.target.closest('a[data-tab], a[href^="#"][data-tab]');
      if (!a) return;
      if (showTab(a.dataset.tab, true)) { e.preventDefault(); closeDrawer(); }
    });
    window.addEventListener('popstate', function () { showTab(location.hash.slice(1) || 'home', false); });
    var start = location.hash.slice(1);
    if (!start || !showTab(start, false)) { setActiveNav('home'); }
  } else {
    var page = document.body.dataset.page;
    var map = { album: 'gallery', favorites: 'gallery', scrapbook: 'gallery', concert: 'gallery', letter: 'letter' };
    if (map[page]) setActiveNav(map[page]);
  }

  window.App = { toast: toast, api: api, confirm: confirmDialog, Lightbox: Lightbox, store: store, showTab: showTab };
})();