<?php
/** POST paths (JSON array), to (album key), csrf → moves photos to another album. */
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
$user = require_login();
require_csrf();

$to = album((string)($_POST['to'] ?? ''));
if (!$to) json_out(['ok' => false, 'error' => 'Choose an album.'], 422);
$paths = json_decode((string)($_POST['paths'] ?? '[]'), true);
if (!is_array($paths) || !$paths) json_out(['ok' => false, 'error' => 'Nothing selected.'], 422);
$paths = array_slice($paths, 0, 200);
if (!is_dir(fs($to['dir']))) mkdir(fs($to['dir']), 0755, true);

$moved = 0;
foreach ($paths as $p) {
    $p = normalize_path((string)$p);
    $from = album_key_from_path($p);
    if (!$from || $from === $to['key'] || strpos($p, '..') !== false || !in_array(ext_of($p), IMG_EXT, true)) continue;
    $srcDir = dirname($p);
    $stem = basename(stem_of($p));
    $new = next_album_name($to['dir'], $to['prefix']);
    $primary = null;
    foreach (IMG_EXT as $x) {
        foreach (["$stem.$x", "$stem." . strtoupper($x)] as $name) {
            if (!is_file(fs("$srcDir/$name"))) continue;
            $dest = "{$to['dir']}/$new." . strtolower($x);
            if (@rename(fs("$srcDir/$name"), fs($dest))) { if (!$primary || $x === 'webp') $primary = $dest; }
        }
    }
    if (!$primary) continue;
    $oldThumb = "$srcDir/thumbs/$stem.webp";
    if (is_file(fs($oldThumb))) {
        if (!is_dir(fs($to['dir'] . '/thumbs'))) mkdir(fs($to['dir'] . '/thumbs'), 0755, true);
        @rename(fs($oldThumb), fs("{$to['dir']}/thumbs/$new.webp"));
    }
    $moved++;
    try {
        $key = strtolower("$srcDir/$stem");
        foreach (db()->query('SELECT id, image_path FROM user_favorites')->fetchAll() as $f)
            if (strtolower(stem_of($f['image_path'])) === $key)
                db()->prepare('UPDATE user_favorites SET image_path = ?, album_name = ? WHERE id = ?')->execute([$primary, $to['key'], $f['id']]);
        $fromA = album($from);
        foreach (db()->query('SELECT id, category, filename FROM pictures')->fetchAll() as $r)
            if (album_key_from_legacy($r['category']) === $from && strtolower($fromA['dir'] . '/' . stem_of($r['filename'])) === $key)
                db()->prepare('UPDATE pictures SET category = ?, filename = ? WHERE id = ?')->execute([$to['key'], basename($primary), $r['id']]);
    } catch (Throwable $e) { error_log('move_image db: ' . $e->getMessage()); }
}
json_out(['ok' => true, 'moved' => $moved]);