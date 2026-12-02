<?php
/** POST post_id → deletes your own post (and its photo/video file). */
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
$user = require_login();
require_csrf();

$id = (int)($_POST['post_id'] ?? 0);
$st = db()->prepare('SELECT id, media FROM posts WHERE id = ? AND user_id = ?');
$st->execute([$id, $user['id']]);
$post = $st->fetch();
if (!$post) json_out(['ok' => false, 'error' => 'Post not found (or not yours).'], 404);

db()->prepare('DELETE FROM posts WHERE id = ? AND user_id = ?')->execute([$id, $user['id']]);

$media = normalize_path((string)$post['media']);
if ($media && starts_with($media, 'uploads/posts/') && strpos($media, '..') === false) {
    foreach (array_unique([$media, stem_of($media) . '.webp']) as $file) {
        if (is_file(fs($file))) @unlink(fs($file));
    }
}
json_out(['ok' => true]);
