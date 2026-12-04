<?php
/**
 * Image helpers: album listing (prefers .webp + thumbnails),
 * and server-side WebP conversion with PHP GD.
 */

const IMG_EXT   = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
const VIDEO_EXT = ['mp4', 'webm', 'mov', 'm4v'];

function ext_of(string $path): string
{
    return strtolower(pathinfo($path, PATHINFO_EXTENSION));
}

function stem_of(string $path): string
{
    $path = normalize_path($path);
    $dot = strrpos($path, '.');
    $slash = strrpos($path, '/');
    return ($dot !== false && ($slash === false || $dot > $slash)) ? substr($path, 0, $dot) : $path;
}

/** "../albums/x.jpg" → "albums/x.jpg" (old favorites were saved with ../) */
function normalize_path(string $path): string
{
    $path = str_replace('\\', '/', trim($path));
    while (starts_with($path, '../')) $path = substr($path, 3);
    while (starts_with($path, './'))  $path = substr($path, 2);
    return ltrim($path, '/');
}

/** If a .webp copy exists next to the file, use it. */
function webp_or(string $path): string
{
    $path = normalize_path($path);
    if (ext_of($path) === 'webp' || ext_of($path) === 'gif') return $path;
    $w = stem_of($path) . '.webp';
    return is_file(fs($w)) ? $w : $path;
}

/** Thumbnail for a photo (thumbs/<name>.webp) or the photo itself. */
function thumb_of(string $path): string
{
    $path = normalize_path($path);
    $t = dirname($path) . '/thumbs/' . basename(stem_of($path)) . '.webp';
    return is_file(fs($t)) ? $t : webp_or($path);
}

function album(string $key): ?array
{
    $albums = cfg('albums', []);
    return isset($albums[$key]) ? $albums[$key] + ['key' => $key] : null;
}

/** Map an old album name (e.g. "ourpicture") to the current key. */
function album_key_from_legacy(string $name): string
{
    $name = strtolower($name);
    foreach (cfg('albums', []) as $key => $a) {
        if ($name === strtolower($key) || in_array($name, array_map('strtolower', $a['legacy'] ?? []), true)) return $key;
    }
    return $name;
}

function album_key_from_path(string $path): ?string
{
    $dir = strtolower(dirname(normalize_path($path)));
    foreach (cfg('albums', []) as $key => $a) {
        if (strtolower($a['dir']) === $dir) return $key;
    }
    return null;
}

/**
 * List the media files in a folder. One entry per photo name:
 * if both "x.jpg" and "x.webp" exist only the webp is shown.
 * Returns [['src','thumb','name','mtime'], ...] oldest → newest.
 */
function list_media(string $dir, array $exts = IMG_EXT): array
{
    static $cache = [];
    $dir = trim(normalize_path($dir), '/');
    $ck = $dir . '|' . implode(',', $exts);
    if (isset($cache[$ck])) return $cache[$ck];

    $abs = fs($dir);
    if (!is_dir($abs)) return $cache[$ck] = [];

    $thumbs = [];
    if (is_dir($abs . '/thumbs')) {
        foreach (scandir($abs . '/thumbs') ?: [] as $t) $thumbs[strtolower($t)] = $t;
    }

    $byStem = [];
    foreach (scandir($abs) ?: [] as $f) {
        if ($f[0] === '.' || !is_file("$abs/$f")) continue;
        $ext = ext_of($f);
        if (!in_array($ext, $exts, true)) continue;
        $stem = substr($f, 0, -(strlen($ext) + 1));
        $k = strtolower($stem);
        $rank = $ext === 'webp' ? 2 : 1;
        if (!isset($byStem[$k]) || $rank > $byStem[$k]['rank']) {
            $byStem[$k] = ['file' => $f, 'stem' => $stem, 'rank' => $rank];
        }
    }

    $out = [];
    foreach ($byStem as $k => $info) {
        $src = $dir . '/' . $info['file'];
        $tn  = $thumbs[$k . '.webp'] ?? null;
        $out[] = [
            'src'   => $src,
            'thumb' => $tn ? $dir . '/thumbs/' . $tn : $src,
            'name'  => $info['stem'],
            'mtime' => (int)@filemtime(fs($src)),
        ];
    }
    usort($out, function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
    return $cache[$ck] = $out;
}

function album_items(string $key): array
{
    $a = album($key);
    return $a ? list_media($a['dir']) : [];
}

function album_cover(string $key): string
{
    $a = album($key);
    if (!$a) return '';
    if (!empty($a['cover']) && is_file(fs($a['cover']))) return thumb_of($a['cover']);
    $items = album_items($key);
    return $items ? end($items)['thumb'] : '';
}

/** Next free filename like "food-019" for an album (never overwrites). */
function next_album_name(string $dir, string $prefix): string
{
    $abs = fs($dir);
    $max = 0;
    $re = '/^' . preg_quote($prefix, '/') . '(\d+)\./i';
    foreach (scandir($abs) ?: [] as $f) {
        if (preg_match($re, $f, $m)) $max = max($max, (int)$m[1]);
    }
    return $prefix . str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
}

/* ======================================================================
 *  Server-side conversion (PHP GD). Used by the converter tool and as a
 *  fallback when a browser can't make WebP itself.
 * ==================================================================== */

function gd_webp_supported(): bool
{
    return function_exists('imagewebp') && function_exists('imagecreatetruecolor');
}

/** Load an image file into a GD resource with EXIF rotation fixed. */
function gd_load(string $file)
{
    $info = @getimagesize($file);
    if (!$info) return null;
    @ini_set('memory_limit', '512M');
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $im = @imagecreatefromjpeg($file); break;
        case IMAGETYPE_PNG:  $im = @imagecreatefrompng($file);  break;
        case IMAGETYPE_GIF:  $im = @imagecreatefromgif($file);  break;
        case IMAGETYPE_WEBP: $im = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : null; break;
        default: $im = null;
    }
    if (!$im) return null;

    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($file);
        $o = (int)($exif['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) {
            $r = imagerotate($im, $rot, 0);
            if ($r) { imagedestroy($im); $im = $r; }
        }
    }
    if (!imageistruecolor($im)) imagepalettetotruecolor($im);
    return $im;
}

/** Resize (keeping proportions) so the longest side ≤ $max. */
function gd_fit($im, int $max)
{
    $w = imagesx($im); $h = imagesy($im);
    $scale = min(1, $max / max($w, $h));
    if ($scale >= 1) return $im;
    $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $out;
}

function gd_save_webp($im, string $dest, int $quality): bool
{
    if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
    imagesavealpha($im, true);
    $tmp = $dest . '.tmp';
    $ok = @imagewebp($im, $tmp, $quality);
    if ($ok && filesize($tmp) > 0) return rename($tmp, $dest);
    @unlink($tmp);
    return false;
}

/**
 * Make "$destFull" (≤ image_max_size) and/or "$destThumb" (≤ thumb_size)
 * from $src. Pass null to skip one. Returns true when all requested files exist.
 */
function make_webp_versions(string $src, ?string $destFull, ?string $destThumb): bool
{
    if (!gd_webp_supported()) return false;
    $im = gd_load($src);
    if (!$im) return false;
    $ok = true;
    $q = (int)cfg('webp_quality', 82);
    if ($destFull) {
        $full = gd_fit($im, (int)cfg('image_max_size', 2048));
        $ok = gd_save_webp($full, $destFull, $q) && $ok;
        if ($full !== $im) imagedestroy($full);
    }
    if ($destThumb) {
        $th = gd_fit($im, (int)cfg('thumb_size', 480));
        $ok = gd_save_webp($th, $destThumb, max(60, $q - 8)) && $ok;
        if ($th !== $im) imagedestroy($th);
    }
    imagedestroy($im);
    return $ok;
}

function thumb_path_for(string $relPath): string
{
    $relPath = normalize_path($relPath);
    return dirname($relPath) . '/thumbs/' . basename(stem_of($relPath)) . '.webp';
}

/** Detect the real type of an uploaded file (doesn't trust the browser). */
function detect_mime(string $file): string
{
    if (class_exists('finfo')) {
        $f = new finfo(FILEINFO_MIME_TYPE);
        $m = $f->file($file);
        if ($m) return $m;
    }
    $i = @getimagesize($file);
    return $i['mime'] ?? 'application/octet-stream';
}

function upload_error_text(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: return 'File is too big for the server (max ' . round(max_upload_bytes() / 1048576) . ' MB).';
        case UPLOAD_ERR_PARTIAL:   return 'Upload was interrupted. Please try again.';
        case UPLOAD_ERR_NO_FILE:   return 'No file was selected.';
        default:                   return 'Upload failed on the server (code ' . $code . ').';
    }
}


/* ======================================================================
 *  Trash: deleted photos are moved to /trash and kept for 30 days.
 * ==================================================================== */
const TRASH_DAYS = 30;

function trash_manifest(): array
{
    $f = fs('trash/manifest.json');
    $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
    return is_array($d) ? $d : [];
}

function trash_save(array $m): void
{
    if (!is_dir(fs('trash'))) mkdir(fs('trash'), 0755, true);
    file_put_contents(fs('trash/manifest.json'), json_encode(array_values($m), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

/** Remove trash items older than TRASH_DAYS for good. */
function trash_purge(): void
{
    $m = trash_manifest(); $keep = [];
    foreach ($m as $it) {
        if (time() - (int)$it['deleted_at'] > TRASH_DAYS * 86400) trash_remove_files($it);
        else $keep[] = $it;
    }
    if (count($keep) !== count($m)) trash_save($keep);
}

function trash_remove_files(array $it): void
{
    foreach ($it['files'] as $f) @unlink(fs('trash/' . $it['id'] . '/' . $f['saved']));
    @rmdir(fs('trash/' . $it['id']));
}

/**
 * Move one photo (all copies + thumbnail) into the trash.
 * Returns true when something was trashed.
 */
function trash_photo(string $path, array $favRows, int $userId): bool
{
    $path = normalize_path($path);
    $dir = dirname($path);
    $stem = basename(stem_of($path));
    $id = date('YmdHis') . '-' . bin2hex(random_bytes(3));
    $files = [];
    $try = [];
    foreach (IMG_EXT as $x) { $try[] = "$dir/$stem.$x"; $try[] = "$dir/$stem." . strtoupper($x); }
    $try[] = "$dir/thumbs/$stem.webp";
    foreach (array_unique($try) as $rel) {
        if (!is_file(fs($rel))) continue;
        if (!is_dir(fs("trash/$id"))) mkdir(fs("trash/$id"), 0755, true);
        $saved = count($files) . '-' . basename($rel);
        if (@rename(fs($rel), fs("trash/$id/$saved"))) $files[] = ['orig' => $rel, 'saved' => $saved];
    }
    if (!$files) return false;
    $m = trash_manifest();
    $m[] = ['id' => $id, 'name' => $stem, 'album' => album_key_from_path($path), 'deleted_at' => time(), 'by' => $userId, 'files' => $files, 'favorites' => $favRows];
    trash_save($m);
    return true;
}