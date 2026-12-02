<?php
require_once __DIR__ . '/includes/layout.php';
$user = require_login();

$pre = $_GET['a'] ?? 'solo';
$albums = cfg('albums', []);
if (!isset($albums[$pre]) && $pre !== 'videos') $pre = array_key_first($albums);

page_start('Upload', ['page' => 'upload']);
?>
<div class="narrow narrow-wide">
  <div class="page-head">
    <a class="back" href="<?= e(url('index.php#gallery')) ?>"><i class="fa-solid fa-arrow-left"></i> Gallery</a>
    <h1 class="page-title">Upload memories <span class="emoji">📸</span></h1>
    <p class="muted">Pick an album, then add as many photos as you like. They're made smaller (WebP) before uploading, so they load fast.</p>
  </div>

  <fieldset class="album-pick" id="albumPick">
    <legend>1. Choose album</legend>
    <?php foreach ($albums as $k => $a): ?>
      <label class="album-opt">
        <input type="radio" name="album" value="<?= e($k) ?>" <?= $pre === $k ? 'checked' : '' ?>>
        <span class="album-opt-card">
          <span class="album-opt-img"><?php if ($c = album_cover($k)): ?><img src="<?= e(url($c)) ?>" alt="" loading="lazy"><?php endif; ?></span>
          <strong><?= e($a['label']) ?></strong>
        </span>
      </label>
    <?php endforeach; ?>
    <label class="album-opt">
      <input type="radio" name="album" value="videos" <?= $pre === 'videos' ? 'checked' : '' ?>>
      <span class="album-opt-card">
        <span class="album-opt-img album-opt-icon"><i class="fa-solid fa-film"></i></span>
        <strong>Videos</strong>
      </span>
    </label>
  </fieldset>

  <p class="step-label">2. Add photos</p>
  <label class="dropzone" id="dropzone" tabindex="0">
    <input type="file" id="fileInput" multiple accept="image/*" hidden>
    <span class="dropzone-icon"><i class="fa-solid fa-images"></i></span>
    <strong id="dzTitle">Tap to choose photos</strong>
    <span class="muted" id="dzHint">or drag & drop them here — select as many as you want</span>
  </label>

  <div class="queue-bar" id="queueBar" hidden>
    <div>
      <strong id="queueTitle">0 photos</strong>
      <span class="muted small" id="queueSub"></span>
    </div>
    <div class="queue-actions">
      <button type="button" class="btn btn-ghost btn-sm" id="clearBtn">Clear</button>
      <button type="button" class="btn btn-accent" id="uploadBtn"><i class="fa-solid fa-cloud-arrow-up"></i> Upload all</button>
    </div>
  </div>
  <div class="progress progress-lg" id="totalProgress" hidden><span></span></div>

  <ul class="queue" id="queue"></ul>

  <div class="done-box card" id="doneBox" hidden>
    <i class="fa-solid fa-circle-check"></i>
    <h3 id="doneTitle">All done!</h3>
    <p class="muted" id="doneText"></p>
    <div class="empty-actions">
      <a class="btn btn-accent" id="viewAlbum" href="#">View album</a>
      <button type="button" class="btn btn-ghost" id="moreBtn">Upload more</button>
    </div>
  </div>
</div>

<script>window.UPLOAD = <?= json_encode([
    'endpoint'  => url('api/upload_image.php'),
    'albumUrls' => array_merge(
        array_combine(array_keys($albums), array_map(function ($k) { return url('html/album.php?a=' . $k); }, array_keys($albums))),
        ['videos' => url('index.php#videos')]
    ),
], JSON_UNESCAPED_SLASHES) ?>;</script>
<?php page_end(['scripts' => ['assets/imagetools.js', 'assets/uploader.js']]); ?>
