<?php
/**
 * Favorites API.
 *  POST action=toggle_favorite, image_path, album_name  → {ok, is_favorite}
 *  POST action=check_favorite,  image_path              → {ok, is_favorite}
 */
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
$user = require_login();
require_csrf();

$action = (string)($_POST['action'] ?? '');
$path   = normalize_path((string)($_POST['image_path'] ?? ''));

// only real photos inside albums/ can be favorited
if ($path === '' || strpos($path, '..') !== false || !starts_with($path, 'albums/') || !in_array(ext_of($path), IMG_EXT, true) || !is_file(fs($path))) {
    json_out(['ok' => false, 'error' => 'That photo was not found.'], 404);
}

$stem = strtolower(stem_of($path));
$st = db()->prepare('SELECT id, image_path FROM user_favorites WHERE user_id = ?');
$st->execute([$user['id']]);
$matches = [];
foreach ($st->fetchAll() as $row) {
    if (strtolower(stem_of($row['image_path'])) === $stem) $matches[] = (int)$row['id'];
}

if ($action === 'check_favorite') {
    json_out(['ok' => true, 'is_favorite' => (bool)$matches]);
}

if ($action === 'toggle_favorite' || $action === 'add' || $action === 'remove') {
    $want = $action === 'add' ? true : ($action === 'remove' ? false : !$matches);
    if (!$want && $matches) {
        $in = implode(',', array_fill(0, count($matches), '?'));
        db()->prepare("DELETE FROM user_favorites WHERE id IN ($in)")->execute($matches);
    } elseif ($want && !$matches) {
        $albumKey = album_key_from_path($path) ?: album_key_from_legacy((string)($_POST['album_name'] ?? 'other'));
        db()->prepare('INSERT INTO user_favorites (user_id, image_path, album_name) VALUES (?, ?, ?)')
            ->execute([$user['id'], $path, $albumKey]);
    }
    json_out(['ok' => true, 'success' => true, 'is_favorite' => $want]);
}

json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
