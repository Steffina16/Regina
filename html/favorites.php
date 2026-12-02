<?php
require_once __DIR__ . '/../includes/layout.php';
$user = require_login();

$st = db()->prepare('SELECT id, image_path, album_name, created_at FROM user_favorites WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$st->execute([$user['id']]);

$items = [];
$counts = [];
$seen = [];
foreach ($st->fetchAll() as $f) {
    $path = webp_or(normalize_path($f['image_path']));
    if (!is_file(fs($path))) continue;                   // photo was deleted → hide it
    $k = strtolower(stem_of($path));
    if (isset($seen[$k])) continue;
    $seen[$k] = true;
    $key = album_key_from_path($path) ?: album_key_from_legacy($f['album_name']);
    $counts[$key] = ($counts[$key] ?? 0) + 1;
    $items[] = [
        'src'   => url($path),
        'thumb' => url(thumb_of($path)),
        'path'  => $path,
        'album' => $key,
        'fav'   => true,
    ];
}

$labels = [];
foreach (cfg('albums', []) as $k => $a) $labels[$k] = $a['label'];

page_start('My Favorites', ['active' => 'gallery', 'page' => 'favorites']);
?>
<div class="page-head">
  <a class="back" href="<?= e(url('index.php#gallery')) ?>"><i class="fa-solid fa-arrow-left"></i> Gallery</a>
  <div class="page-title-row">
    <div>
      <h1 class="page-title">My Favorites <span class="emoji">❤️</span></h1>
      <p class="muted"><span id="favCount"><?= count($items) ?></span> saved moments</p>
    </div>
  </div>
  <?php if (count($counts) > 1): ?>
  <div class="chips" id="filters" role="group" aria-label="Filter by album">
    <button type="button" class="chip is-on" data-filter="all">All (<?= count($items) ?>)</button>
    <?php foreach ($counts as $k => $n): ?>
      <button type="button" class="chip" data-filter="<?= e($k) ?>"><?= e($labels[$k] ?? ucfirst($k)) ?> (<?= $n ?>)</button>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<div class="photo-grid" id="grid"></div>
<div class="grid-sentinel" id="sentinel"></div>

<div class="empty card" id="favEmpty" <?= $items ? 'hidden' : '' ?>>
  <i class="fa-regular fa-heart"></i>
  <h3>No favorites yet</h3>
  <p>Tap the heart on any photo to save it here.</p>
  <div class="empty-actions">
    <?php foreach (cfg('albums', []) as $k => $a): ?>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('html/album.php?a=' . $k)) ?>"><?= e($a['label']) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<script>window.GALLERY = <?= json_encode([
    'mode'   => 'favorites',
    'items'  => $items,
    'labels' => $labels,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;</script>
<?php page_end(['scripts' => ['assets/gallery.js']]); ?>
