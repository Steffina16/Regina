/* =====================================================================
 *  Home page: hero slideshow, recent photos, feed composer, delete
 *  post, and the relationship quiz.
 * ===================================================================== */
(function () {
  'use strict';
  var A = window.APP;
  var $ = function (id) { return document.getElementById(id); };

  /* ---------------- Hero slideshow (loads one photo at a time) ---------------- */
  var slides = Array.prototype.slice.call(document.querySelectorAll('.hero-slide'));
  var blur = $('heroBlur');
  function mark(s) {
    var f = function () {
      // tall / square photos (selfies) are shown whole on wide screens instead of being cropped
      s.classList.toggle('is-portrait', s.naturalHeight >= s.naturalWidth * 0.9);
      if (s.classList.contains('is-on') && blur) { blur.src = s.src; blur.classList.add('is-on'); }
    };
    if (s.complete && s.naturalWidth) f(); else s.addEventListener('load', f, { once: true });
  }
  slides.forEach(mark);
  if (slides.length > 1 && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var cur = 0;
    function prep(i) { var s = slides[i]; if (s.dataset.src) { s.src = s.dataset.src; s.removeAttribute('data-src'); mark(s); } }
    prep(1);
    setInterval(function () {
      if (document.hidden) return;
      var next = (cur + 1) % slides.length;
      var go = function () {
        slides[cur].classList.remove('is-on'); slides[next].classList.add('is-on'); cur = next;
        if (blur) blur.src = slides[cur].src;
        prep((cur + 1) % slides.length);
      };
      if (slides[next].complete) go(); else slides[next].onload = go;
    }, 5000);
  }

  /* ---------------- Recently added → lightbox ---------------- */
  var strip = $('recentStrip');
  if (strip && window.RECENT) {
    strip.addEventListener('click', function (e) {
      var b = e.target.closest('.strip-item'); if (!b) return;
      App.Lightbox.open(window.RECENT, +b.dataset.index);
    });
  }

  /* ---------------- Composer ---------------- */
  var form = $('composer');
  if (form) {
    var text = $('composerText'), fileIn = $('composerFile'), preview = $('composerPreview');
    var info = $('composerInfo'), submit = $('composerSubmit'), prog = $('composerProgress');
    var attached = null, prepared = null, preparing = null;

    function autosize() { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 320) + 'px'; }
    text.addEventListener('input', autosize);
    text.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) form.requestSubmit ? form.requestSubmit() : submit.click(); });

    fileIn.addEventListener('change', function () {
      var f = fileIn.files[0]; fileIn.value = '';
      if (!f) return;
      attached = f; prepared = null;
      var media = preview.querySelector('.composer-preview-media');
      var url = URL.createObjectURL(f);
      media.innerHTML = /^video\//.test(f.type) ? '<video src="' + url + '" muted playsinline controls></video>' : '<img alt="" src="' + url + '">';
      preview.hidden = false;
      if (/^image\//.test(f.type)) {
        info.textContent = 'Optimizing photo…';
        preparing = ImageTools.process(f, { thumb: false }).then(function (out) {
          prepared = out;
          info.textContent = out ? ImageTools.formatBytes(f.size) + ' → ' + ImageTools.formatBytes(out.full.size) + ' (WebP)' : ImageTools.formatBytes(f.size);
        }).catch(function () { info.textContent = ImageTools.formatBytes(f.size); });
      } else {
        preparing = null;
        info.textContent = ImageTools.formatBytes(f.size) + (f.size > A.maxUpload ? ' — too big (max ' + ImageTools.formatBytes(A.maxUpload) + ')' : '');
      }
    });

    $('composerRemove').addEventListener('click', clearAttachment);
    function clearAttachment() {
      attached = prepared = preparing = null;
      preview.hidden = true; preview.querySelector('.composer-preview-media').innerHTML = ''; info.textContent = '';
    }

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var content = text.value.trim();
      if (!content && !attached) { text.focus(); App.toast('Write something or add a photo first', 'info'); return; }
      submit.disabled = true; submit.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Posting';
      if (preparing) { try { await preparing; } catch (err) {} }

      var fd = new FormData();
      fd.append('content', content);
      fd.append('csrf', A.csrf);
      if (attached) {
        if (prepared) fd.append('media', prepared.full, 'photo.' + prepared.ext);
        else fd.append('media', attached, attached.name);
      }
      prog.hidden = !attached;
      var res = await sendPost(fd, function (p) { prog.firstElementChild.style.width = Math.round(p * 100) + '%'; });
      prog.hidden = true; prog.firstElementChild.style.width = '0';
      submit.disabled = false; submit.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Post';
      if (!res.ok) { App.toast(res.error || 'Could not post', 'error'); return; }

      var feed = $('feed');
      feed.insertAdjacentHTML('afterbegin', res.html);
      var el = feed.firstElementChild; el.classList.add('is-new');
      $('feedEmpty').hidden = true;
      text.value = ''; autosize(); clearAttachment();
      App.toast('Posted 💌');
    });

    function sendPost(fd, onProgress) {
      return new Promise(function (resolve) {
        var x = new XMLHttpRequest();
        x.open('POST', A.base + 'api/create_post.php');
        x.setRequestHeader('X-CSRF-Token', A.csrf);
        x.setRequestHeader('Accept', 'application/json');
        x.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(e.loaded / e.total); };
        x.onload = function () { try { resolve(JSON.parse(x.responseText)); } catch (err) { resolve({ ok: false, error: 'Server error (' + x.status + ')' }); } };
        x.onerror = function () { resolve({ ok: false, error: 'No connection. Please try again.' }); };
        x.send(fd);
      });
    }
  }

  /* ---------------- Delete post ---------------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-delete-post]'); if (!b) return;
    var id = b.getAttribute('data-delete-post');
    App.confirm({ title: 'Delete this post?', text: 'This can’t be undone.', ok: 'Delete' }).then(function (yes) {
      if (!yes) return;
      App.api('api/delete_post.php', { post_id: id }).then(function (res) {
        if (!res.ok) { App.toast(res.error || 'Could not delete', 'error'); return; }
        var post = document.querySelector('.post[data-post-id="' + id + '"]');
        if (post) { post.classList.add('is-leaving'); setTimeout(function () { post.remove(); if (!document.querySelector('#feed .post')) $('feedEmpty').hidden = false; }, 250); }
        App.toast('Post deleted');
      });
    });
  });

  /* ---------------- Quiz ---------------- */
  var QUESTIONS = [
    { q: 'Where did we first meet?', a: ['At church', 'In school', 'Through mutual friends', 'Social media'], c: 0 },
    { q: "What's my favorite thing about you?", a: ['Your smile', 'Your kindness', 'Your sense of humor', 'All of the above'], c: 3 },
    { q: 'Where was our first date?', a: ['Coffee shop', 'Movie night', 'Church event', 'Dinner date'], c: 3 },
    { q: "What's my first gift for you?", a: ['Necklace', 'Ballpen', 'R5-15', 'Bracelet'], c: 3 },
    { q: "What's my favorite food?", a: ['Stir fry baguio beans', 'Adobong baboy', 'Pares', 'Sinigang'], c: 0 },
    { q: "What's my favorite…?", a: ['Games', 'Regina', 'Food', 'All of the above'], c: 1 }
  ];
  var startBtn = $('quizStart');
  if (startBtn) {
    var qi = 0, score = 0, locked = false;
    startBtn.addEventListener('click', begin);
    function begin() {
      qi = 0; score = 0;
      $('quizIntro').hidden = true; $('quizResult').hidden = true; $('quizBody').hidden = false;
      show();
    }
    function show() {
      var item = QUESTIONS[qi]; locked = false;
      $('quizStep').textContent = 'Question ' + (qi + 1) + ' of ' + QUESTIONS.length;
      $('quizBar').style.width = (qi / QUESTIONS.length * 100) + '%';
      $('quizQ').textContent = item.q;
      var box = $('quizAnswers'); box.innerHTML = '';
      item.a.forEach(function (ans, i) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'quiz-answer'; b.textContent = ans;
        b.addEventListener('click', function () { pick(i, b); });
        box.appendChild(b);
      });
    }
    function pick(i, btn) {
      if (locked) return; locked = true;
      var item = QUESTIONS[qi], btns = $('quizAnswers').children;
      if (i === item.c) { score++; btn.classList.add('is-right'); }
      else { btn.classList.add('is-wrong'); btns[item.c].classList.add('is-right'); }
      setTimeout(function () { qi++; if (qi < QUESTIONS.length) show(); else result(); }, 900);
    }
    function result() {
      var pct = Math.round(score / QUESTIONS.length * 100);
      var msg = pct >= 90 ? "Wow perfect, mahal na mahal talaga natin ang isa't isa <3"
        : pct >= 50 ? 'Bakit may mali, hindi mo ba ako mahal?' : 'Siguro may iba ka na :<';
      $('quizBody').hidden = true;
      var r = $('quizResult'); r.hidden = false;
      r.innerHTML = '<span class="quiz-emoji">' + (pct >= 90 ? '💖' : pct >= 50 ? '🥺' : '💔') + '</span>' +
        '<h2>' + score + ' / ' + QUESTIONS.length + '</h2><p class="quiz-pct">' + pct + '%</p><p></p>' +
        '<button type="button" class="btn btn-accent" id="quizAgain">Try again</button>';
      r.querySelector('p:not(.quiz-pct)').textContent = msg;
      $('quizAgain').addEventListener('click', begin);
    }
  }
})();