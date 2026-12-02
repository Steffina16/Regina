<?php
/**
 * POST content, media (optional photo/video), csrf → {ok, html}
 * Photos arrive already converted to WebP by the browser; if not, the
 * server converts them.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/posts.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
if (empty($_FILES) && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out(['ok' => false, 'error' => 'File is too big for the server (max ' . round(max_upload_bytes() / 1048576) . ' MB).'], 413);
}
$user = require_login();
require_csrf();

$content = trim((string)($_POST['content'] ?? ''));
if (function_exists('mb_substr')) $content = mb_substr($content, 0, 5000);

$mediaPath = null;
$mediaType = 'image';
$f = $_FILES['media'] ?? null;

if ($f && !is_array($f['error']) && $f['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($f['error'] !== UPLOAD_ERR_OK) json_out(['ok' => false, 'error' => upload_error_text((int)$f['error'])], 422);
    $mime = detect_mime($f['tmp_name']);
    $images = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $videos = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'video/x-m4v' => 'm4v'];

    $dir = 'uploads/posts';
    if (!is_dir(fs($dir))) mkdir(fs($dir), 0755, true);
    $name = str_replace('.', '', uniqid('', true));

    if (isset($images[$mime])) {
        $ext = $images[$mime];
        if (!in_array($ext, ['webp', 'gif'], true) && gd_webp_supported() && make_webp_versions($f['tmp_name'], fs("$dir/$name.webp"), null)) {
            $mediaPath = "$dir/$name.webp";
        } elseif (move_uploaded_file($f['tmp_name'], fs("$dir/$name.$ext"))) {
            $mediaPath = "$dir/$name.$ext";
        }
    } elseif (isset($videos[$mime])) {
        $mediaType = 'video';
        if (move_uploaded_file($f['tmp_name'], fs("$dir/$name.{$videos[$mime]}"))) $mediaPath = "$dir/$name.{$videos[$mime]}";
    } else {
        json_out(['ok' => false, 'error' => 'Please attach a photo or an MP4/WebM/MOV video.'], 415);
    }
    if (!$mediaPath) json_out(['ok' => false, 'error' => 'Could not save the attachment.'], 500);
}

if ($content === '' && !$mediaPath) json_out(['ok' => false, 'error' => 'Write something or add a photo first.'], 422);

db()->prepare('INSERT INTO posts (user_id, content, media, media_type) VALUES (?, ?, ?, ?)')
    ->execute([$user['id'], $content, $mediaPath, $mediaType]);
$id = (int)db()->lastInsertId();

$st = db()->prepare('SELECT p.*, u.username, u.avatar FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?');
$st->execute([$id]);
$post = $st->fetch();

/* render with links relative to index.php (the page that shows the feed) */
ob_start();
$html = render_post($post, $user);
ob_end_clean();
$html = str_replace(['src="../', 'data-lightbox-src="../'], ['src="', 'data-lightbox-src="'], $html);

json_out(['ok' => true, 'html' => $html]);
