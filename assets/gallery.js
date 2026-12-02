/* =====================================================================
 *  Photo grid for album pages and the favorites page.
 *  Loads thumbnails in batches while you scroll; full photo in lightbox.
 * ===================================================================== */
(function () {
  'use strict';
  var G = window.GALLERY, A = window.APP;
  if (!G) return;
  var grid = document.getElementById('grid'), sentinel = document.getElementById('sentinel');
  var BATCH = 48;
  var all = G.items.slice();
  var view = [], shown = 0, filter = 'all', sort = 'new';

  function build() {
    view = all.filter(function (it) {
      return (filter === 'all' || it.album === filter) && (G.mode !== 'favorites' || it.fav);
    });
    if (G.mode === 'album' && sort === 'new') view.reverse();
    grid.innerHTML = '';
    shown = 0;
    more();
  }

  function tile(it, i) {
    var el = document.createElement('div');
    el.className = 'tile';
    el.innerHTML =
      '<button type="button" class="tile-open" aria-label="Open photo ' + (i + 1) + '">' +
      '<img alt="" loading="lazy" decoding="async"></button>' +
      (A.loggedIn ? '<button type="button" class="tile-fav" aria-label="Favorite"><i class="fa-heart"></i></button>' : '') +
      (G.mode === 'favorites' && G.labels && G.labels[it.album] ? '<span class="tile-tag"></span>' : '');
    var img = el.querySelector('img');
    img.src = it.thumb;
    img.onload = function () { el.classList.add('is-loaded'); };
    img.onerror = function () { if (img.src !== it.src) img.src = it.src; else el.classList.add('is-broken'); };
    if (el.querySelector('.tile-tag')) el.querySelector('.tile-tag').textContent = G.labels[it.album];
    el.querySelector('.tile-open').addEventListener('click', function () { openAt(view.indexOf(it)); });
    var fav = el.querySelector('.tile-fav');
    if (fav) {
      paintFav(fav, it.fav);
      fav.addEventListener('click', function (e) { e.stopPropagation(); toggleFav(it); });
    }
    it.el = el;
    return el;
  }

  function paintFav(btn, on) {
    btn.classList.toggle('is-on', !!on);
    btn.firstElementChild.className = (on ? 'fa-solid' : 'fa-regular') + ' fa-heart';
    btn.setAttribute('aria-label', on ? 'Remove from favorites' : 'Add to favorites');
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
  }

  function more() {
    var frag = document.createDocumentFragment();
    var end = Math.min(shown + BATCH, view.length);
    for (var i = shown; i < end; i++) frag.appendChild(tile(view[i], i));
    grid.appendChild(frag);
    shown = end;
  }

  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (entries) {
      if (entries[0].isIntersecting && shown < view.length) more();
    }, { rootMargin: '800px 0px' }).observe(sentinel);
  } else {
    window.addEventListener('scroll', function () {
      if (shown < view.length && window.innerHeight + window.scrollY > document.body.offsetHeight - 1200) more();
    });
  }

  function openAt(i) {
    App.Lightbox.open(view.map(function (it) {
      return { src: it.src, fav: { path: it.path, on: it.fav }, ref: it };
    }), i, {
      onFav: function (lbItem) { return toggleFav(lbItem.ref); }
    });
  }

  function toggleFav(it, forceOn) {
    if (it.busy) return Promise.resolve();
    it.busy = true;
    var target = typeof forceOn === 'boolean' ? forceOn : !it.fav;
    // update right away, roll back if the server says no
    setFavUI(it, target);
    return App.api('api/favorite.php', {
      action: target ? 'add' : 'remove', image_path: it.path, album_name: G.album || it.album || ''
    }).then(function (res) {
      it.busy = false;
      if (!res.ok) { setFavUI(it, !target); App.toast(res.error || 'Could not update favorite', 'error'); return !target; }
      if (G.mode === 'favorites' && !target) removedFromFavorites(it);
      else App.toast(target ? 'Added to favorites ❤️' : 'Removed from favorites');
      return target;
    });
  }

  function setFavUI(it, on) {
    it.fav = on;
    var b = it.el && it.el.querySelector('.tile-fav');
    if (b) paintFav(b, on);
    var cur = App.Lightbox.current();
    if (cur && cur.ref === it) App.Lightbox.setFav(on);
  }

  /* favorites page: tile disappears, with Undo */
  function removedFromFavorites(it) {
    if (it.el) it.el.classList.add('is-leaving');
    setTimeout(function () { if (it.el && !it.fav) it.el.remove(); }, 250);
    updateCount();
    App.toast('Removed from favorites', 'info', {
      action: 'Undo',
      duration: 5000,
      onAction: function () {
        toggleFav(it, true).then(function (on) {
          if (on) { build(); updateCount(); }
        });
      }
    });
  }

  function updateCount() {
    var n = all.filter(function (it) { return it.fav; }).length;
    var c = document.getElementById('favCount'); if (c) c.textContent = n;
    var empty = document.getElementById('favEmpty'); if (empty) empty.hidden = n > 0;
  }

  /* sort buttons (albums) */
  document.querySelectorAll('[data-sort]').forEach(function (b) {
    b.addEventListener('click', function () {
      sort = b.dataset.sort;
      document.querySelectorAll('[data-sort]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      build();
    });
  });

  /* album filter chips (favorites) */
  document.querySelectorAll('[data-filter]').forEach(function (b) {
    b.addEventListener('click', function () {
      filter = b.dataset.filter;
      document.querySelectorAll('[data-filter]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      build();
    });
  });

  build();
})();
