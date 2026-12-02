<?php
/**
 * Receives ONE photo (or video) per request — the browser sends many
 * one after another, so there is no limit on how many you upload.
 *
 * POST album, image (file), thumb (optional small webp), csrf
 */
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
if (empty($_FILES) && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out(['ok' => false, 'error' => 'File is too big for the server (max ' . round(max_upload_bytes() / 1048576) . ' MB).'], 413);
}
$user = require_login();
require_csrf();

$albumKey = (string)($_POST['album'] ?? '');
$isVideoAlbum = $albumKey === 'videos';
$a = $isVideoAlbum ? ['dir' => cfg('videos_dir', 'albums/videos'), 'prefix' => 'video-', 'key' => 'videos'] : album($albumKey);
if (!$a) json_out(['ok' => false, 'error' => 'Unknown album.'], 422);

$f = $_FILES['image'] ?? null;
if (!$f || !is_array($f) || is_array($f['error'])) json_out(['ok' => false, 'error' => 'No file received.'], 422);
if ($f['error'] !== UPLOAD_ERR_OK) json_out(['ok' => false, 'error' => upload_error_text((int)$f['error'])], 422);
if (!is_uploaded_file($f['tmp_name'])) json_out(['ok' => false, 'error' => 'Invalid upload.'], 422);

$mime = detect_mime($f['tmp_name']);
$imageTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
$videoTypes = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'video/x-m4v' => 'm4v'];

if ($isVideoAlbum) {
    if (!isset($videoTypes[$mime])) json_out(['ok' => false, 'error' => 'Only MP4, WebM or MOV videos can go in Videos.'], 415);
    $ext = $videoTypes[$mime];
} else {
    if (!isset($imageTypes[$mime])) json_out(['ok' => false, 'error' => 'This file is not a supported photo (JPG, PNG, GIF, WebP).'], 415);
    $ext = $imageTypes[$mime];
}

$dir = $a['dir'];
if (!is_dir(fs($dir)) && !mkdir(fs($dir), 0755, true)) json_out(['ok' => false, 'error' => 'Server folder is not writable.'], 500);

/* ---- reserve a unique name (never overwrites an existing photo) ---- */
$base = null;
for ($try = 0; $try < 20; $try++) {
    $candidate = next_album_name($dir, $a['prefix']);
    $lock = @fopen(fs("$dir/$candidate.lock"), 'x');
    if ($lock) {
        $taken = false;
        foreach (array_merge(array_values($imageTypes), array_values($videoTypes)) as $x) {
            if (is_file(fs("$dir/$candidate.$x"))) { $taken = true; break; }
        }
        if (!$taken) { $base = $candidate; break; }
        fclose($lock); @unlink(fs("$dir/$candidate.lock"));
    }
    usleep(50000 + random_int(0, 100000));
}
if (!$base) json_out(['ok' => false, 'error' => 'Server is busy, please retry.'], 503);
$lockFile = fs("$dir/$base.lock");

try {
    $final = null;
    $thumbRel = null;

    if ($isVideoAlbum) {
        $final = "$dir/$base.$ext";
        if (!move_uploaded_file($f['tmp_name'], fs($final))) throw new RuntimeException('Could not save the video.');
    } else {
        /* photo already WebP (made by the browser) → keep as is */
        if ($ext === 'webp' || $ext === 'gif' || !gd_webp_supported()) {
            $final = "$dir/$base.$ext";
            if (!move_uploaded_file($f['tmp_name'], fs($final))) throw new RuntimeException('Could not save the photo.');
        } else {
            /* old browser sent JPG/PNG → convert on the server */
            $final = "$dir/$base.webp";
            if (!make_webp_versions($f['tmp_name'], fs($final), null)) {
                $final = "$dir/$base.$ext";
                if (!move_uploaded_file($f['tmp_name'], fs($final))) throw new RuntimeException('Could not save the photo.');
            }
        }

        /* thumbnail: use the one from the browser if valid, else make it here */
        $thumbRel = thumb_path_for($final);
        $t = $_FILES['thumb'] ?? null;
        $thumbOk = false;
        if ($t && !is_array($t['error']) && $t['error'] === UPLOAD_ERR_OK && detect_mime($t['tmp_name']) === 'image/webp') {
            if (!is_dir(dirname(fs($thumbRel)))) mkdir(dirname(fs($thumbRel)), 0755, true);
            $thumbOk = move_uploaded_file($t['tmp_name'], fs($thumbRel));
        }
        if (!$thumbOk && !make_webp_versions(fs($final), null, fs($thumbRel))) $thumbRel = null;
    }

    try {
        db()->prepare('INSERT INTO pictures (category, filename) VALUES (?, ?)')->execute([$a['key'], basename($final)]);
    } catch (Throwable $e) {
        error_log('pictures insert failed: ' . $e->getMessage());   // photo is saved anyway
    }

    $resp = [
        'ok'    => true,
        'name'  => basename($final),
        'src'   => $final,
        'thumb' => $thumbRel ?: $final,
        'size'  => filesize(fs($final)),
    ];
    $code = 200;
} catch (Throwable $e) {
    error_log('upload failed: ' . $e->getMessage());
    $resp = ['ok' => false, 'error' => $e->getMessage()];
    $code = 500;
}
if (is_resource($lock)) fclose($lock);
@unlink($lockFile);
json_out($resp, $code);
