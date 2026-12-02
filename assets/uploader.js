/* =====================================================================
 *  Multi-photo uploader: pick/drag many files → converted to WebP in the
 *  browser → uploaded 2 at a time with per-file progress & retry.
 * ===================================================================== */
(function () {
  'use strict';
  var U = window.UPLOAD, A = window.APP;
  var $ = function (id) { return document.getElementById(id); };
  var input = $('fileInput'), dz = $('dropzone'), queueEl = $('queue');
  var bar = $('queueBar'), btn = $('uploadBtn'), clearBtn = $('clearBtn');
  var total = $('totalProgress'), doneBox = $('doneBox');
  var CONCURRENCY = 2;
  var items = [], running = false, seq = 0, wakeLock = null;

  function album() { var r = document.querySelector('input[name="album"]:checked'); return r ? r.value : ''; }
  function isVideoAlbum() { return album() === 'videos'; }

  function syncAlbumMode() {
    var v = isVideoAlbum();
    input.accept = v ? 'video/mp4,video/webm,video/quicktime' : 'image/*';
    $('dzTitle').textContent = v ? 'Tap to choose videos' : 'Tap to choose photos';
    $('dzHint').textContent = v
      ? 'MP4 / MOV / WebM, up to ' + ImageTools.formatBytes(A.maxUpload) + ' each'
      : 'or drag & drop them here — select as many as you want';
  }
  document.querySelectorAll('input[name="album"]').forEach(function (r) {
    r.addEventListener('change', function () {
      if (running) return;
      syncAlbumMode();
      // files that don't fit the new album are flagged
      items.forEach(function (it) { if (it.status === 'waiting') validate(it); render(it); });
      updateBar();
    });
  });
  syncAlbumMode();

  /* ---------- adding files ---------- */
  input.addEventListener('change', function () { addFiles(input.files); input.value = ''; });
  dz.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
  ['dragenter', 'dragover'].forEach(function (ev) {
    dz.addEventListener(ev, function (e) { e.preventDefault(); dz.classList.add('is-over'); });
  });
  ['dragleave', 'drop'].forEach(function (ev) {
    dz.addEventListener(ev, function (e) { e.preventDefault(); dz.classList.remove('is-over'); });
  });
  dz.addEventListener('drop', function (e) { if (e.dataTransfer) addFiles(e.dataTransfer.files); });
  document.addEventListener('paste', function (e) {
    if (e.clipboardData && e.clipboardData.files.length) addFiles(e.clipboardData.files);
  });

  function validate(it) {
    var f = it.file, v = isVideoAlbum();
    it.error = '';
    if (v && !/^video\//.test(f.type)) it.error = 'Not a video';
    else if (!v && !/^image\//.test(f.type) && !/\.(heic|heif|jpe?g|png|gif|webp)$/i.test(f.name)) it.error = 'Not a photo';
    else if (v && f.size > A.maxUpload) it.error = 'Too big (max ' + ImageTools.formatBytes(A.maxUpload) + ')';
    it.status = it.error ? 'invalid' : 'waiting';
  }

  function addFiles(list) {
    if (!list || !list.length) return;
    doneBox.hidden = true;
    var added = 0;
    Array.prototype.forEach.call(list, function (file) {
      var dupe = items.some(function (it) { return it.file.name === file.name && it.file.size === file.size && it.status !== 'done'; });
      if (dupe) return;
      var it = { id: ++seq, file: file, status: 'waiting', progress: 0, error: '' };
      validate(it);
      it.el = buildRow(it);
      queueEl.appendChild(it.el);
      items.push(it);
      render(it);
      added++;
    });
    if (added) toast(added + (added === 1 ? ' file' : ' files') + ' added');
    updateBar();
  }

  /* ---------- rows ---------- */
  function buildRow(it) {
    var li = document.createElement('li');
    li.className = 'q-item';
    var thumb = document.createElement('div');
    thumb.className = 'q-thumb';
    if (/^image\//.test(it.file.type) && it.file.type !== 'image/heic') {
      var img = document.createElement('img');
      img.alt = ''; img.decoding = 'async'; img.loading = 'lazy';
      img.src = it.preview = URL.createObjectURL(it.file);
      thumb.appendChild(img);
    } else {
      thumb.innerHTML = '<i class="fa-solid ' + (/^video\//.test(it.file.type) ? 'fa-film' : 'fa-image') + '"></i>';
    }
    li.appendChild(thumb);
    li.insertAdjacentHTML('beforeend',
      '<div class="q-info"><span class="q-name"></span><span class="q-status"></span>' +
      '<div class="progress"><span></span></div></div>' +
      '<button type="button" class="icon-btn icon-btn-sm q-act" aria-label="Remove"><i class="fa-solid fa-xmark"></i></button>');
    li.querySelector('.q-name').textContent = it.file.name;
    li.querySelector('.q-act').addEventListener('click', function () {
      if (it.status === 'failed') { it.status = 'waiting'; it.error = ''; render(it); updateBar(); if (!running) start(); return; }
      if (it.status === 'uploading' || it.status === 'converting') return;
      remove(it);
    });
    return li;
  }

  function remove(it) {
    if (it.preview) URL.revokeObjectURL(it.preview);
    it.el.remove();
    items = items.filter(function (x) { return x !== it; });
    updateBar();
  }

  function render(it) {
    var s = it.el.querySelector('.q-status'), p = it.el.querySelector('.progress span'), act = it.el.querySelector('.q-act');
    it.el.dataset.status = it.status;
    var size = ImageTools.formatBytes(it.file.size);
    var text = {
      waiting: 'Ready · ' + size,
      invalid: it.error,
      converting: 'Making it smaller…',
      uploading: 'Uploading ' + Math.round(it.progress * 100) + '%' + (it.newSize ? ' · ' + ImageTools.formatBytes(it.newSize) : ''),
      done: '✓ Saved' + (it.newSize && it.newSize < it.file.size ? ' · ' + size + ' → ' + ImageTools.formatBytes(it.newSize) : ''),
      failed: it.error || 'Failed'
    }[it.status];
    s.textContent = text;
    p.style.width = (it.status === 'done' ? 100 : it.status === 'uploading' ? Math.round(it.progress * 100) : it.status === 'converting' ? 5 : 0) + '%';
    act.hidden = it.status === 'uploading' || it.status === 'converting' || it.status === 'done';
    act.setAttribute('aria-label', it.status === 'failed' ? 'Retry' : 'Remove');
    act.innerHTML = it.status === 'failed' ? '<i class="fa-solid fa-rotate-right"></i>' : '<i class="fa-solid fa-xmark"></i>';
  }

  function counts() {
    var c = { waiting: 0, invalid: 0, done: 0, failed: 0, busy: 0 };
    items.forEach(function (it) {
      if (it.status === 'uploading' || it.status === 'converting') c.busy++;
      else c[it.status]++;
    });
    return c;
  }

  function updateBar() {
    var c = counts(), n = items.length;
    bar.hidden = n === 0;
    var noun = isVideoAlbum() ? 'video' : 'photo';
    $('queueTitle').textContent = n + ' ' + noun + (n === 1 ? '' : 's');
    var parts = [];
    if (c.done) parts.push(c.done + ' uploaded');
    if (c.waiting) parts.push(c.waiting + ' ready');
    if (c.failed) parts.push(c.failed + ' failed');
    if (c.invalid) parts.push(c.invalid + ' skipped');
    $('queueSub').textContent = parts.join(' · ');
    btn.disabled = running || c.waiting === 0;
    btn.innerHTML = running ? '<i class="fa-solid fa-spinner fa-spin"></i> Uploading…' : '<i class="fa-solid fa-cloud-arrow-up"></i> Upload ' + (c.waiting ? c.waiting + ' ' : '') + (c.waiting === 1 ? noun : noun + 's');
    clearBtn.disabled = running;
    document.querySelectorAll('input[name="album"]').forEach(function (r) { r.disabled = running; });

    var active = items.filter(function (it) { return it.status !== 'invalid'; });
    var prog = active.reduce(function (s, it) { return s + (it.status === 'done' ? 1 : it.status === 'uploading' ? it.progress : 0); }, 0);
    total.hidden = !running && !c.done;
    total.firstElementChild.style.width = active.length ? (prog / active.length * 100) + '%' : '0';
  }

  clearBtn.addEventListener('click', function () {
    items.slice().forEach(remove);
    doneBox.hidden = true;
  });

  /* ---------- uploading ---------- */
  btn.addEventListener('click', start);

  async function start() {
    if (running) return;
    if (!counts().waiting) return;
    running = true;
    doneBox.hidden = true;
    updateBar();
    try { if (navigator.wakeLock) wakeLock = await navigator.wakeLock.request('screen'); } catch (e) {}
    var workers = [];
    for (var i = 0; i < CONCURRENCY; i++) workers.push(worker());
    await Promise.all(workers);
    running = false;
    if (wakeLock) { wakeLock.release().catch(function () {}); wakeLock = null; }
    updateBar();
    finish();
  }

  async function worker() {
    for (;;) {
      var it = items.find(function (x) { return x.status === 'waiting'; });
      if (!it) return;
      await uploadOne(it);
      updateBar();
    }
  }

  async function uploadOne(it) {
    var alb = album(), fd = new FormData();
    fd.append('album', alb);
    fd.append('csrf', A.csrf);
    var name = it.file.name.replace(/\.[^.]+$/, '') || 'photo';

    if (alb !== 'videos') {
      it.status = 'converting'; render(it);
      var out = null;
      try { out = await ImageTools.process(it.file); } catch (e) { out = null; }
      if (out) {
        fd.append('image', out.full, name + '.' + out.ext);
        if (out.thumb) fd.append('thumb', out.thumb, name + '-thumb.webp');
        it.newSize = out.full.size;
      } else {
        fd.append('image', it.file, it.file.name);
        it.newSize = it.file.size;
      }
      if (it.newSize > A.maxUpload) { it.status = 'failed'; it.error = 'Too big even after shrinking (' + ImageTools.formatBytes(it.newSize) + ')'; render(it); return; }
    } else {
      fd.append('image', it.file, it.file.name);
    }

    it.status = 'uploading'; it.progress = 0; render(it);
    try {
      var res = await send(fd, function (p) { it.progress = p; render(it); updateBar(); });
      if (!res.ok) throw new Error(res.error || 'Upload failed');
      it.status = 'done'; it.result = res;
      if (res.thumb && it.el.querySelector('img')) it.el.querySelector('img').src = A.base + encodePath(res.thumb);
      if (it.preview) { URL.revokeObjectURL(it.preview); it.preview = null; }
    } catch (e) {
      it.status = 'failed';
      it.error = (e && e.message) || 'Upload failed — tap ↻ to retry';
    }
    render(it);
  }

  function send(fd, onProgress) {
    return new Promise(function (resolve, reject) {
      var xhr = new XMLHttpRequest();
      xhr.open('POST', U.endpoint);
      xhr.setRequestHeader('X-CSRF-Token', A.csrf);
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.timeout = 5 * 60 * 1000;
      xhr.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(e.loaded / e.total); };
      xhr.onload = function () {
        var data = null;
        try { data = JSON.parse(xhr.responseText); } catch (e) {}
        if (data) return resolve(data);
        reject(new Error(xhr.status === 413 ? 'File too big for the server' : 'Server error (' + xhr.status + ') — tap ↻ to retry'));
      };
      xhr.onerror = function () { reject(new Error('No connection — tap ↻ to retry')); };
      xhr.ontimeout = function () { reject(new Error('Took too long — tap ↻ to retry')); };
      xhr.send(fd);
    });
  }

  function encodePath(p) { return p.split('/').map(encodeURIComponent).join('/'); }

  function finish() {
    var c = counts();
    if (!c.done && !c.failed) return;
    doneBox.hidden = false;
    doneBox.classList.toggle('has-fail', c.failed > 0);
    var noun = isVideoAlbum() ? 'video' : 'photo';
    $('doneTitle').textContent = c.failed ? 'Almost done' : 'All done! 🎉';
    var saved = items.reduce(function (s, it) { return it.status === 'done' && it.newSize ? s + Math.max(0, it.file.size - it.newSize) : s; }, 0);
    $('doneText').textContent = c.done + ' ' + noun + (c.done === 1 ? '' : 's') + ' uploaded' +
      (saved > 1048576 ? ', ' + ImageTools.formatBytes(saved) + ' smaller' : '') +
      (c.failed ? '. ' + c.failed + ' failed — tap ↻ on them to retry.' : '.');
    $('viewAlbum').href = U.albumUrls[album()] || '#';
    doneBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  $('moreBtn').addEventListener('click', function () {
    items.filter(function (it) { return it.status === 'done'; }).forEach(remove);
    doneBox.hidden = true;
    input.click();
  });

  window.addEventListener('beforeunload', function (e) {
    if (running) { e.preventDefault(); e.returnValue = ''; }
  });

  function toast(msg, type) { if (window.App && App.toast) App.toast(msg, type); }
})();
