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
  var selecting = false, selected = [];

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
    el.querySelector('.tile-open').addEventListener('click', function () {
      if (selecting) return toggleSelect(it);
      openAt(view.indexOf(it));
    });
    if (selected.indexOf(it) > -1) el.classList.add('is-selected');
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
      onFav: function (lbItem) { return toggleFav(lbItem.ref); },
      onDelete: (G.mode === 'album' && A.isAdmin) ? function (lbItem) {
        return confirmDelete([lbItem.ref]);
      } : null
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

  /* ---------- delete ---------- */
  function confirmDelete(its) {
    var n = its.length;
    return App.confirm({
      title: n === 1 ? 'Delete this photo?' : 'Delete ' + n + ' photos?',
      text: 'They go to the Trash for 30 days, where you can restore them.',
      ok: 'Delete'
    }).then(function (yes) {
      if (!yes) return false;
      return App.api('api/delete_image.php', { paths: JSON.stringify(its.map(function (x) { return x.path; })) }).then(function (res) {
        if (!res.ok) { App.toast(res.error || 'Could not delete', 'error'); return false; }
        its.forEach(function (it) { all.splice(all.indexOf(it), 1); view.splice(view.indexOf(it), 1); if (it.el) it.el.remove(); });
        selected = selected.filter(function (x) { return its.indexOf(x) < 0; });
        var c = document.getElementById('albumCount'); if (c) c.textContent = all.length;
        App.toast(res.deleted === 1 ? 'Photo deleted' : res.deleted + ' photos deleted');
        updateSel();
        return true;
      });
    });
  }

  var selBtn = document.getElementById('selectBtn'), selBar = document.getElementById('selectBar');
  function toggleSelect(it) {
    var i = selected.indexOf(it);
    if (i > -1) selected.splice(i, 1); else selected.push(it);
    if (it.el) it.el.classList.toggle('is-selected', i < 0);
    updateSel();
  }
  function updateSel() {
    if (!selBar) return;
    document.getElementById('selCount').textContent = selected.length + ' selected';
    var d = document.getElementById('selDelete'); if (d) d.disabled = !selected.length;
    document.getElementById('selMove').disabled = !selected.length;
  }
  function setSelecting(on) {
    selecting = on; selected = [];
    grid.classList.toggle('is-selecting', on);
    selBar.hidden = !on;
    grid.querySelectorAll('.tile.is-selected').forEach(function (t) { t.classList.remove('is-selected'); });
    updateSel();
  }
  if (selBtn) {
    selBtn.addEventListener('click', function () { setSelecting(!selecting); });
    document.getElementById('selCancel').addEventListener('click', function () { setSelecting(false); });
    var delBtn = document.getElementById('selDelete');
    if (delBtn) delBtn.addEventListener('click', function () {
      confirmDelete(selected.slice()).then(function (ok) { if (ok) setSelecting(false); });
    });

    /* move to another album */
    var mm = document.getElementById('moveModal');
    function closeMove() { mm.classList.remove('is-open'); setTimeout(function () { mm.hidden = true; }, 200); }
    document.getElementById('selMove').addEventListener('click', function () {
      mm.hidden = false; requestAnimationFrame(function () { mm.classList.add('is-open'); });
    });
    document.getElementById('moveCancel').addEventListener('click', closeMove);
    mm.addEventListener('click', function (e) { if (e.target === mm) closeMove(); });
    mm.querySelectorAll('[data-move-to]').forEach(function (b) {
      b.addEventListener('click', function () {
        var its = selected.slice(); closeMove();
        App.api('api/move_image.php', { to: b.dataset.moveTo, paths: JSON.stringify(its.map(function (x) { return x.path; })) }).then(function (res) {
          if (!res.ok) { App.toast(res.error || 'Could not move', 'error'); return; }
          its.forEach(function (it) { all.splice(all.indexOf(it), 1); view.splice(view.indexOf(it), 1); if (it.el) it.el.remove(); });
          var c = document.getElementById('albumCount'); if (c) c.textContent = all.length;
          setSelecting(false);
          App.toast(res.moved + (res.moved === 1 ? ' photo' : ' photos') + ' moved 📁');
        });
      });
    });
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