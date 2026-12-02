<?php
/**
 * ONE-TIME TOOL: convert existing photos to WebP + make thumbnails,
 * then update the database. Safe to run again (skips finished files).
 * Only usernames listed in config.php → 'admins' can open it.
 */
require_once __DIR__ . '/../includes/layout.php';

$user = require_login();
if (!is_admin()) {
    flash('Only the site admin can use that tool.', 'error');
    redirect('index.php');
}

const CONVERT_EXT = ['jpg', 'jpeg', 'png'];

/** Every folder with photos: albums/* (recursive) and uploads/posts. */
function media_dirs(): array
{
    $out = [];
    $walk = function ($rel) use (&$walk, &$out) {
        $abs = fs($rel);
        if (!is_dir($abs)) return;
        $out[] = $rel;
        foreach (scandir($abs) ?: [] as $d) {
            if ($d[0] === '.' || $d === 'thumbs') continue;
            if (is_dir("$abs/$d")) $walk("$rel/$d");
        }
    };
    $walk('albums');
    if (is_dir(fs('uploads/posts'))) $out[] = 'uploads/posts';
    return $out;
}

function wants_thumbs(string $dir): bool
{
    return starts_with($dir, 'albums/') && !starts_with($dir, 'albums/avatar') && $dir !== cfg('videos_dir', 'albums/videos');
}

/** List of work: [['src'=>rel, 'webp'=>bool, 'thumb'=>bool], ...] */
function pending_work(): array
{
    $failed = $_SESSION['convert_failed'] ?? [];
    $work = [];
    foreach (media_dirs() as $dir) {
        $abs = fs($dir);
        $files = scandir($abs) ?: [];
        $have = array_flip(array_map('strtolower', $files));
        $thumbs = is_dir("$abs/thumbs") ? array_flip(array_map('strtolower', scandir("$abs/thumbs") ?: [])) : [];
        foreach ($files as $f) {
            if ($f[0] === '.' || !is_file("$abs/$f")) continue;
            $ext = ext_of($f);
            if (!in_array($ext, IMG_EXT, true)) continue;
            $rel = "$dir/$f";
            if (isset($failed[$rel])) continue;
            $stem = strtolower(substr($f, 0, -strlen($ext) - 1));
            $needWebp = in_array($ext, CONVERT_EXT, true) && !isset($have["$stem.webp"]);
            // a .jpg with a .webp twin gets its thumbnail from the webp
            if (!$needWebp && in_array($ext, CONVERT_EXT, true)) continue;
            $needThumb = wants_thumbs($dir) && !isset($thumbs["$stem.webp"]);
            if ($needWebp || $needThumb) $work[] = ['src' => $rel, 'webp' => $needWebp, 'thumb' => $needThumb];
        }
    }
    return $work;
}

function originals_with_webp(): array
{
    $list = [];
    foreach (media_dirs() as $dir) {
        $abs = fs($dir);
        foreach (scandir($abs) ?: [] as $f) {
            if (!in_array(ext_of($f), CONVERT_EXT, true)) continue;
            $stem = substr($f, 0, -strlen(ext_of($f)) - 1);
            if (is_file("$abs/$stem.webp") && filesize("$abs/$stem.webp") > 0) $list[] = "$dir/$f";
        }
    }
    return $list;
}

/** Point database rows at the .webp files. Returns number of rows changed. */
function update_database(): int
{
    $pdo = db();
    $n = 0;
    $swap = function ($path) {
        $path = normalize_path((string)$path);
        if ($path === '' || !in_array(ext_of($path), CONVERT_EXT, true)) return $path;
        $w = stem_of($path) . '.webp';
        return is_file(fs($w)) ? $w : $path;
    };

    // pictures (upload log)
    foreach ($pdo->query('SELECT id, category, filename FROM pictures')->fetchAll() as $r) {
        $a = album($r['category']) ?: album(album_key_from_legacy($r['category']));
        if (!$a) continue;
        $new = basename($swap($a['dir'] . '/' . $r['filename']));
        if ($new !== $r['filename']) { $pdo->prepare('UPDATE pictures SET filename = ? WHERE id = ?')->execute([$new, $r['id']]); $n++; }
    }
    // posts
    foreach ($pdo->query("SELECT id, media FROM posts WHERE media IS NOT NULL AND media <> ''")->fetchAll() as $r) {
        $new = $swap($r['media']);
        if ($new !== $r['media']) { $pdo->prepare('UPDATE posts SET media = ? WHERE id = ?')->execute([$new, $r['id']]); $n++; }
    }
    // avatars
    foreach ($pdo->query("SELECT id, avatar FROM users WHERE avatar IS NOT NULL AND avatar <> ''")->fetchAll() as $r) {
        $new = $swap($r['avatar']);
        if ($new !== $r['avatar']) { $pdo->prepare('UPDATE users SET avatar = ? WHERE id = ?')->execute([$new, $r['id']]); $n++; }
    }
    // favorites: remove "../", unify album names, .jpg → .webp
    foreach ($pdo->query('SELECT id, user_id, image_path, album_name FROM user_favorites')->fetchAll() as $r) {
        $newPath = $swap($r['image_path']);
        $newAlbum = album_key_from_path($newPath) ?: album_key_from_legacy((string)$r['album_name']);
        if ($newPath === $r['image_path'] && $newAlbum === $r['album_name']) continue;
        try {
            $pdo->prepare('UPDATE user_favorites SET image_path = ?, album_name = ? WHERE id = ?')->execute([$newPath, $newAlbum, $r['id']]);
        } catch (PDOException $e) {
            $pdo->prepare('DELETE FROM user_favorites WHERE id = ?')->execute([$r['id']]);   // duplicate of an existing favorite
        }
        $n++;
    }
    return $n;
}

/* ===================== AJAX actions ===================== */
$action = $_POST['action'] ?? '';
if ($action !== '') {
    require_csrf();
    @set_time_limit(60);

    if ($action === 'status') {
        $work = pending_work();
        json_out([
            'ok'        => true,
            'gd'        => gd_webp_supported(),
            'pending'   => count($work),
            'needWebp'  => count(array_filter($work, function ($w) { return $w['webp']; })),
            'originals' => count(originals_with_webp()),
            'failed'    => count($_SESSION['convert_failed'] ?? []),
        ]);
    }

    if ($action === 'batch') {
        if (!gd_webp_supported()) json_out(['ok' => false, 'error' => 'This server cannot make WebP (PHP GD without WebP).']);
        $start = microtime(true);
        $done = 0; $saved = 0; $errors = [];
        foreach (pending_work() as $w) {
            if (microtime(true) - $start > 12) break;              // stay under the host's time limit
            $src = fs($w['src']);
            $before = (int)@filesize($src);
            $full = $w['webp'] ? fs(stem_of($w['src']) . '.webp') : null;
            $thumb = $w['thumb'] ? fs(thumb_path_for($w['src'])) : null;
            // thumbnail from the new webp when we just made it (smaller to decode)
            $ok = make_webp_versions($src, $full, null);
            if ($ok && $thumb) $ok = make_webp_versions($full && is_file($full) ? $full : $src, null, $thumb);
            if ($ok) {
                $done++;
                if ($full && is_file($full)) $saved += max(0, $before - filesize($full));
            } else {
                $_SESSION['convert_failed'][$w['src']] = true;
                $errors[] = $w['src'];
            }
        }
        json_out(['ok' => true, 'done' => $done, 'saved' => $saved, 'errors' => $errors, 'pending' => count(pending_work())]);
    }

    if ($action === 'db') {
        json_out(['ok' => true, 'changed' => update_database()]);
    }

    if ($action === 'cleanup') {
        update_database();                       // make sure nothing points to the old files
        $deleted = 0; $freed = 0;
        foreach (originals_with_webp() as $rel) {
            $sz = (int)filesize(fs($rel));
            if (@unlink(fs($rel))) { $deleted++; $freed += $sz; }
        }
        json_out(['ok' => true, 'deleted' => $deleted, 'freed' => $freed]);
    }

    if ($action === 'reset_failed') {
        unset($_SESSION['convert_failed']);
        json_out(['ok' => true]);
    }
    json_out(['ok' => false, 'error' => 'Unknown action'], 400);
}

/* ===================== Page ===================== */
page_start('Speed up photos', ['page' => 'tools']);
?>
<div class="narrow">
  <div class="page-head">
    <a class="back" href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Home</a>
    <h1 class="page-title">Speed up old photos ⚡</h1>
    <p class="muted">Converts every existing JPG/PNG to WebP, makes small thumbnails for the gallery grids, and updates the database. New uploads are already done automatically — you only need this once.</p>
  </div>

  <div class="card form-card" style="display:grid;gap:16px">
    <div id="cvStatus" class="muted">Checking your photos…</div>
    <div class="progress progress-lg" id="cvBar" hidden><span></span></div>
    <div id="cvLog" class="small muted"></div>

    <button type="button" class="btn btn-accent btn-lg" id="cvStart" disabled><i class="fa-solid fa-wand-magic-sparkles"></i> Convert photos</button>

    <details class="pw-change" id="cvCleanBox" hidden>
      <summary><i class="fa-solid fa-broom"></i> Optional: delete the old JPG/PNG files</summary>
      <p class="small muted" style="margin:6px 0 12px">The WebP copies are already used everywhere. Deleting the originals frees hosting space. <strong>Download a backup of your albums folder first</strong> if you want to keep the full-size originals.</p>
      <button type="button" class="btn btn-danger btn-block" id="cvClean">Delete <span id="cvOrigCount">0</span> original files</button>
    </details>
  </div>
</div>

<?php page_end(['inline' => <<<'JS'
<script>
(function(){
  var $=function(id){return document.getElementById(id);};
  var startBtn=$('cvStart'), status=$('cvStatus'), bar=$('cvBar'), log=$('cvLog');
  var total=0, savedTotal=0, failed=[];
  function call(action){ return App.api('tools/convert.php',{action:action}); }

  function refresh(){
    return call('status').then(function(s){
      if(!s.ok){ status.textContent=s.error||'Error'; return s; }
      if(!s.gd){ status.innerHTML='⚠️ This server\'s PHP cannot create WebP images, so old photos can\'t be converted here. New uploads are still converted in the browser.'; startBtn.disabled=true; return s; }
      status.innerHTML = s.pending ? '<strong>'+s.pending+'</strong> photos to process ('+s.needWebp+' need WebP).' : '✅ All photos are WebP and have thumbnails.';
      if(s.failed) status.innerHTML += '<br><span class="small">'+s.failed+' file(s) could not be read and were skipped.</span>';
      startBtn.disabled=false;
      startBtn.innerHTML = s.pending ? '<i class="fa-solid fa-wand-magic-sparkles"></i> Convert '+s.pending+' photos' : '<i class="fa-solid fa-database"></i> Re-check database links';
      $('cvCleanBox').hidden = !s.originals || s.pending>0;
      $('cvOrigCount').textContent = s.originals;
      return s;
    });
  }

  startBtn.addEventListener('click', function(){
    startBtn.disabled=true; bar.hidden=false;
    refresh().then(function(s){ total=s.pending||0; step(); });
  });

  function step(){
    call('batch').then(function(r){
      if(!r.ok){ status.textContent=r.error; startBtn.disabled=false; return; }
      savedTotal+=r.saved; failed=failed.concat(r.errors||[]);
      var done=total-r.pending;
      bar.firstElementChild.style.width=(total? done/total*100 : 100)+'%';
      status.innerHTML='Working… <strong>'+done+' / '+total+'</strong> — please keep this page open.';
      log.textContent=ImageToolsLite(savedTotal)+' saved so far'+(failed.length?' · '+failed.length+' skipped':'');
      if(r.pending>0 && (r.done>0 || (r.errors||[]).length>0)) return step();
      status.textContent='Updating database links…';
      call('db').then(function(d){
        bar.firstElementChild.style.width='100%';
        App.toast('Done! '+ImageToolsLite(savedTotal)+' smaller 🎉');
        log.textContent='Finished. '+ImageToolsLite(savedTotal)+' saved, '+d.changed+' database links updated.'+(failed.length?' Skipped: '+failed.join(', '):'');
        refresh();
      });
    }).catch(function(){ status.textContent='Connection problem — tap the button to continue.'; startBtn.disabled=false; });
  }

  $('cvClean').addEventListener('click', function(){
    App.confirm({title:'Delete original files?',text:'The WebP copies stay. This cannot be undone.',ok:'Delete'}).then(function(y){
      if(!y) return;
      call('cleanup').then(function(r){ App.toast(r.ok?('Deleted '+r.deleted+' files, freed '+ImageToolsLite(r.freed)):(r.error||'Error'), r.ok?'success':'error'); refresh(); });
    });
  });

  function ImageToolsLite(n){ return n>1048576?(n/1048576).toFixed(1)+' MB':Math.round(n/1024)+' KB'; }
  refresh();
})();
</script>
JS]); ?>
