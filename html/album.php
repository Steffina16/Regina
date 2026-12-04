<?php
require_once __DIR__ . '/../includes/layout.php';

$key = $ALBUM_KEY ?? ($_GET['a'] ?? '');
$a = album((string)$key);
if (!$a) redirect('index.php#gallery');

$user  = current_user();
$items = album_items($a['key']);

// this user's favorites (compared by name without extension, so .jpg → .webp still matches)
$favStems = [];
if ($user) {
    $st = db()->prepare('SELECT image_path FROM user_favorites WHERE user_id = ?');
    $st->execute([$user['id']]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $p) $favStems[strtolower(stem_of($p))] = true;
}

$data = [];
foreach ($items as $it) {
    $data[] = [
        'src'   => url($it['src']),
        'thumb' => url($it['thumb']),
        'path'  => $it['src'],
        'fav'   => isset($favStems[strtolower(stem_of($it['src']))]),
    ];
}

page_start($a['title'], ['active' => 'gallery', 'page' => 'album']);
?>
<div class="page-head">
  <a class="back" href="<?= e(url('index.php#gallery')) ?>"><i class="fa-solid fa-arrow-left"></i> Gallery</a>
  <div class="page-title-row">
    <div>
      <h1 class="page-title"><?= e($a['title']) ?> <span class="emoji"><?= e($a['emoji'] ?? '') ?></span></h1>
      <p class="muted"><span id="albumCount"><?= count($items) ?></span> photos</p>
    </div>
    <div class="page-tools">
      <div class="seg" role="group" aria-label="Sort">
        <button type="button" class="seg-btn is-on" data-sort="new">Newest</button>
        <button type="button" class="seg-btn" data-sort="old">Oldest</button>
      </div>
      <?php if ($user && $items): ?>
        <button type="button" class="btn btn-ghost btn-sm" id="selectBtn"><i class="fa-regular fa-square-check"></i><span class="hide-mobile"> Select</span></button>
      <?php endif; ?>
      <?php if ($user): ?>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('html/favorites.php')) ?>"><i class="fa-solid fa-heart"></i><span class="hide-mobile"> Favorites</span></a>
        <a class="btn btn-accent btn-sm" href="<?= e(url('upload.php?a=' . $a['key'])) ?>"><i class="fa-solid fa-plus"></i><span class="hide-mobile"> Add photos</span></a>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="select-bar" id="selectBar" hidden>
  <strong id="selCount">0 selected</strong>
  <div>
    <button type="button" class="btn btn-ghost btn-sm" id="selCancel">Cancel</button>
    <button type="button" class="btn btn-ghost btn-sm" id="selMove" disabled><i class="fa-solid fa-arrow-right-arrow-left"></i> Move</button>
    <?php if (is_admin()): ?><button type="button" class="btn btn-danger btn-sm" id="selDelete" disabled><i class="fa-regular fa-trash-can"></i> Delete</button><?php endif; ?>
  </div>
</div>
<div class="photo-grid" id="grid" aria-live="polite"></div>
<div class="grid-sentinel" id="sentinel"></div>

<?php if (!$items): ?>
  <div class="empty card">
    <i class="fa-regular fa-images"></i>
    <h3>No photos here yet</h3>
    <?php if ($user): ?><a class="btn btn-accent" href="<?= e(url('upload.php?a=' . $a['key'])) ?>">Upload the first ones</a><?php endif; ?>
  </div>
<?php endif; ?>

<div class="modal" id="moveModal" hidden role="dialog" aria-modal="true">
  <div class="modal-card">
    <h3>Move to which album?</h3>
    <div class="move-list">
      <?php foreach (cfg('albums', []) as $k => $al): if ($k === $a['key']) continue; ?>
        <button type="button" class="btn btn-ghost btn-block" data-move-to="<?= e($k) ?>"><?= e($al['emoji'] ?? '') ?> <?= e($al['label']) ?></button>
      <?php endforeach; ?>
    </div>
    <div class="modal-actions"><button type="button" class="btn btn-ghost" id="moveCancel">Cancel</button></div>
  </div>
</div>

<script>window.GALLERY = <?= json_encode([
    'mode'  => 'album',
    'album' => $a['key'],
    'items' => $data,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;</script>
<?php page_end(['scripts' => ['assets/gallery.js']]); ?>