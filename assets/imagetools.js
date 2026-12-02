/* =====================================================================
 *  ImageTools — shrinks photos and converts them to WebP in the browser
 *  before upload. 5 MB phone photos usually become 300–700 KB.
 * ===================================================================== */
(function () {
  'use strict';

  var webpSupport = null;
  function canEncodeWebp() {
    if (webpSupport !== null) return Promise.resolve(webpSupport);
    return new Promise(function (resolve) {
      var c = document.createElement('canvas'); c.width = c.height = 2;
      if (!c.toBlob) { webpSupport = false; return resolve(false); }
      c.toBlob(function (b) { webpSupport = !!b && b.type === 'image/webp'; resolve(webpSupport); }, 'image/webp', 0.8);
    });
  }

  function decode(file) {
    // createImageBitmap respects the phone's rotation (EXIF) in modern browsers
    if (window.createImageBitmap) {
      return createImageBitmap(file, { imageOrientation: 'from-image' })
        .catch(function () { return createImageBitmap(file); })
        .catch(function () { return decodeWithImg(file); });
    }
    return decodeWithImg(file);
  }

  function decodeWithImg(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () { resolve(img); setTimeout(function () { URL.revokeObjectURL(url); }, 1000); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('Cannot read this image')); };
      img.src = url;
    });
  }

  function draw(source, maxSize) {
    var w = source.width || source.naturalWidth, h = source.height || source.naturalHeight;
    var scale = Math.min(1, maxSize / Math.max(w, h));
    var cw = Math.max(1, Math.round(w * scale)), ch = Math.max(1, Math.round(h * scale));
    var c = document.createElement('canvas'); c.width = cw; c.height = ch;
    var ctx = c.getContext('2d');
    ctx.imageSmoothingEnabled = true; ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(source, 0, 0, cw, ch);
    return { canvas: c, width: cw, height: ch };
  }

  function toBlob(canvas, type, q) {
    return new Promise(function (resolve) { canvas.toBlob(function (b) { resolve(b); }, type, q); });
  }

  /**
   * process(file, {maxSize, thumbSize, quality, thumb:true})
   * → {full:Blob, thumb:Blob|null, ext:'webp'|'jpg', width, height}
   * → null when the file should be uploaded untouched (GIF, unreadable…)
   */
  async function process(file, opts) {
    opts = opts || {};
    var A = window.APP || {};
    var maxSize = opts.maxSize || A.imgMax || 2048;
    var thumbSize = opts.thumbSize || A.thumbMax || 480;
    var quality = opts.quality || A.quality || 0.82;
    if (!file || !/^image\//.test(file.type || 'image/')) return null;
    if (file.type === 'image/gif') return null;          // keep animations

    var src;
    try { src = await decode(file); } catch (e) { return null; }   // e.g. HEIC on Android → server handles

    var webp = await canEncodeWebp();
    var type = webp ? 'image/webp' : 'image/jpeg';
    var big = draw(src, maxSize);
    var full = await toBlob(big.canvas, type, quality);

    // already small webp? keep the original if ours is bigger
    if (file.type === 'image/webp' && full && full.size >= file.size && Math.max(big.width, big.height) >= Math.max(src.width || 0, src.height || 0)) full = file;

    var thumb = null;
    if (opts.thumb !== false && webp) {
      var small = draw(big.canvas, thumbSize);
      thumb = await toBlob(small.canvas, 'image/webp', Math.max(0.6, quality - 0.1));
      small.canvas.width = small.canvas.height = 0;
    }
    if (src.close) src.close();
    big.canvas.width = big.canvas.height = 0;            // free memory on phones
    if (!full) return null;
    return { full: full, thumb: thumb, ext: full.type === 'image/webp' ? 'webp' : 'jpg', width: big.width, height: big.height };
  }

  function formatBytes(n) {
    if (!n && n !== 0) return '';
    if (n < 1024) return n + ' B';
    if (n < 1048576) return Math.round(n / 1024) + ' KB';
    return (n / 1048576).toFixed(1) + ' MB';
  }

  window.ImageTools = { process: process, formatBytes: formatBytes, canEncodeWebp: canEncodeWebp };
})();
