<?php
/**
 * POST paths (JSON array), csrf → moves photos to the trash (admin only).
 * They can be restored from tools/trash.php for 30 days.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
$user = require_login();
require_csrf();
if (!is_admin()) json_out(['ok' => false, 'error' => 'Only the site admin can delete photos.'], 403);

$paths = json_decode((string)($_POST['paths'] ?? '[]'), true);
if (!is_array($paths) || !$paths) json_out(['ok' => false, 'error' => 'Nothing selected.'], 422);
$paths = array_slice($paths, 0, 200);

trash_purge();
$favs = db()->query('SELECT id, user_id, image_path, album_name FROM user_favorites')->fetchAll();
$deleted = 0;
foreach ($paths as $p) {
    $p = normalize_path((string)$p);
    if (!album_key_from_path($p) || strpos($p, '..') !== false || !in_array(ext_of($p), IMG_EXT, true)) continue;
    $key = strtolower(stem_of($p));
    $mine = [];
    foreach ($favs as $f) if (strtolower(stem_of($f['image_path'])) === $key) $mine[] = $f;
    if (!trash_photo($p, $mine, (int)$user['id'])) continue;
    $deleted++;
    try {
        foreach ($mine as $f) db()->prepare('DELETE FROM user_favorites WHERE id = ?')->execute([$f['id']]);
        $a = album(album_key_from_path($p));
        foreach (db()->query('SELECT id, category, filename FROM pictures')->fetchAll() as $r) {
            if ($a && album_key_from_legacy($r['category']) === $a['key'] && strtolower($a['dir'] . '/' . stem_of($r['filename'])) === $key)
                db()->prepare('DELETE FROM pictures WHERE id = ?')->execute([$r['id']]);
        }
    } catch (Throwable $e) { error_log('delete_image db: ' . $e->getMessage()); }
}
json_out(['ok' => true, 'deleted' => $deleted]);