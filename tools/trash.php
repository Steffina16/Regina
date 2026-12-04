<?php
/** Trash: restore or permanently delete photos (admin only). Items older than 30 days vanish. */
require_once __DIR__ . '/../includes/layout.php';
$user = require_login();
if (!is_admin()) { flash('Only the site admin can open the trash.', 'error'); redirect('index.php'); }

trash_purge();

/* show a trashed file (the trash folder itself is blocked from the web) */
if (isset($_GET['img'])) {
    foreach (trash_manifest() as $it) {
        if ($it['id'] !== $_GET['img']) continue;
        foreach ($it['files'] as $f) {
            if (strpos($f['orig'], '/thumbs/') !== false) continue;
            $file = fs('trash/' . $it['id'] . '/' . $f['saved']);
            if (!is_file($file)) continue;
            header('Content-Type: ' . detect_mime($file));
            header('Cache-Control: private, max-age=3600');
            readfile($file);
            exit;
        }
    }
    http_response_code(404); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $ids = array_filter((array)($_POST['ids'] ?? []), 'is_string');
    $m = trash_manifest(); $keep = []; $n = 0;
    foreach ($m as $it) {
        $hit = $action === 'empty' || in_array($it['id'], $ids, true);
        if (!$hit) { $keep[] = $it; continue; }
        if ($action === 'restore') {
            $dir = dirname($it['files'][0]['orig']);
            $stem = $it['name'];
            // if the name is taken again, give it a fresh one
            $taken = false;
            foreach ($it['files'] as $f) if (is_file(fs($f['orig']))) $taken = true;
            $a = album($it['album'] ?? '');
            $newStem = $taken && $a ? next_album_name($a['dir'], $a['prefix']) : $stem;
            $primary = null;
            foreach ($it['files'] as $f) {
                $orig = $f['orig'];
                $dest = dirname($orig) . '/' . ($newStem !== $stem ? preg_replace('/^' . preg_quote($stem, '/') . '/', $newStem, basename($orig)) : basename($orig));
                if (!is_dir(fs(dirname($dest)))) mkdir(fs(dirname($dest)), 0755, true);
                if (@rename(fs('trash/' . $it['id'] . '/' . $f['saved']), fs($dest)) && strpos($dest, '/thumbs/') === false && (!$primary || ext_of($dest) === 'webp')) $primary = $dest;
            }
            @rmdir(fs('trash/' . $it['id']));
            if ($primary) {
                try {
                    foreach ($it['favorites'] ?? [] as $fv)
                        db()->prepare('INSERT INTO user_favorites (user_id, image_path, album_name) VALUES (?, ?, ?)')->execute([$fv['user_id'], $primary, $fv['album_name']]);
                } catch (Throwable $e) {}
                $n++;
            }
        } else {
            trash_remove_files($it); $n++;
        }
    }
    trash_save($keep);
    flash($action === 'restore' ? "$n photo(s) restored 🎉" : "$n photo(s) deleted forever", 'success');
    redirect('tools/trash.php');
}

$items = array_reverse(trash_manifest());
page_start('Trash', ['page' => 'tools']);
?>
<div class="page-head">
  <a class="back" href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Home</a>
  <div class="page-title-row">
    <div>
      <h1 class="page-title">Trash <span class="emoji">🗑️</span></h1>
      <p class="muted">Deleted photos stay here for <?= TRASH_DAYS ?> days, then disappear for good.</p>
    </div>
    <?php if ($items): ?>
    <form method="post" onsubmit="return confirm('Delete everything in the trash forever?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="empty">
      <button class="btn btn-ghost btn-sm" type="submit">Empty trash</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<?php if (!$items): ?>
  <div class="empty card"><i class="fa-regular fa-trash-can"></i><h3>Trash is empty</h3><p>Photos you delete will show up here so you can restore them.</p></div>
<?php else: ?>
<div class="trash-grid">
  <?php foreach ($items as $it): $a = album($it['album'] ?? ''); $left = max(0, TRASH_DAYS - (int)floor((time() - $it['deleted_at']) / 86400)); ?>
    <div class="trash-item card">
      <img src="<?= e(url('tools/trash.php?img=' . $it['id'])) ?>" alt="" loading="lazy">
      <div class="trash-meta"><strong><?= e($a['label'] ?? 'Album') ?></strong><span class="muted"><?= $left ?> days left</span></div>
      <form method="post" class="trash-actions">
        <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= e($it['id']) ?>">
        <button class="btn btn-accent btn-sm" name="action" value="restore" type="submit">Restore</button>
        <button class="btn btn-ghost btn-sm" name="action" value="forever" type="submit" onclick="return confirm('Delete this photo forever?')"><i class="fa-regular fa-trash-can"></i></button>
      </form>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_end(); ?>