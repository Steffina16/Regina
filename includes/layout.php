<?php
/**
 * Shared page shell: <head>, top bar, mobile tab bar, settings drawer.
 *
 *   page_start('Title', ['active' => 'gallery']);
 *   ... page content ...
 *   page_end(['scripts' => ['assets/gallery.js']]);
 */
require_once __DIR__ . '/bootstrap.php';

const ACCENTS = [
    'rose'     => ['#e0457b', 'Rose'],
    'coral'    => ['#e8664f', 'Coral'],
    'berry'    => ['#b03a7a', 'Berry'],
    'lavender' => ['#8a63c9', 'Lavender'],
    'sky'      => ['#2f8fc0', 'Sky'],
    'mint'     => ['#23987a', 'Mint'],
];

function asset(string $path): string
{
    $v = @filemtime(fs($path)) ?: 1;      // cache-busting so updates show immediately
    return url($path) . '?v=' . $v;
}

function nav_items(): array
{
    return [
        'home'    => ['index.php#home',    'fa-heart',          'Home'],
        'feed'    => ['index.php#feed',    'fa-comment-dots',   'Feed'],
        'gallery' => ['index.php#gallery', 'fa-images',         'Gallery'],
        'videos'  => ['index.php#videos',  'fa-film',           'Videos'],
        'quiz'    => ['index.php#quiz',    'fa-circle-question','Quiz'],
        'letter'  => ['html/message.php',  'fa-envelope-open-text', 'Letter'],
    ];
}

function page_start(string $title, array $o = []): void
{
    $user   = current_user();
    $active = $o['active'] ?? '';
    $bare   = !empty($o['bare']);
    $site   = cfg('site_name', 'Our Memories');
    $full   = $title === $site ? $site : "$title · $site";
    $accentsJs = json_encode(array_map(function ($a) { return $a[0]; }, ACCENTS));
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#e0457b">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(BASE) ?>">
<title><?= e($full) ?></title>
<link rel="icon" href="<?= e(url('albums/placeholder/logo.png')) ?>">
<script>
/* apply saved theme before the page paints (no white flash) */
(function(){try{
  var d=document.documentElement, A=<?= $accentsJs ?>;
  var t=localStorage.getItem('theme'); if(t==='dark'||(!t&&matchMedia('(prefers-color-scheme: dark)').matches)) d.classList.add('dark');
  var a=localStorage.getItem('accent'); if(a&&A[a]) d.style.setProperty('--accent',A[a]);
}catch(e){}})();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,700&family=Fraunces:ital,opsz,wght@0,9..144,500;0,9..144,600;1,9..144,500;1,9..144,600&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
<?= $o['head'] ?? '' ?>
</head>
<body class="<?= e($o['body_class'] ?? '') ?><?= $bare ? ' is-bare' : '' ?>" data-page="<?= e($o['page'] ?? $active) ?>">
<a class="skip-link" href="#main">Skip to content</a>
<?php if (!$bare): ?>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="<?= e(url('index.php#home')) ?>" data-tab="home">
      <span class="brand-mark"><i class="fa-solid fa-heart"></i></span>
      <span class="brand-name"><?= e($site) ?></span>
    </a>

    <nav class="topnav" aria-label="Main">
      <?php foreach (nav_items() as $k => [$href, $icon, $label]): ?>
        <a href="<?= e(url($href)) ?>" class="topnav-link<?= $active === $k ? ' is-active' : '' ?>" data-tab="<?= e($k) ?>">
          <i class="fa-solid <?= e($icon) ?>"></i><span><?= e($label) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="topbar-actions">
      <?php if ($user): ?>
        <a class="btn btn-accent btn-sm hide-mobile" href="<?= e(url('upload.php')) ?>"><i class="fa-solid fa-cloud-arrow-up"></i> Upload</a>
      <?php endif; ?>
      <button class="icon-btn" type="button" data-open-drawer aria-label="Menu and settings">
        <?php if ($user): ?>
          <?= avatar_html($user, 'avatar avatar-sm') ?>
        <?php else: ?>
          <i class="fa-solid fa-bars"></i>
        <?php endif; ?>
      </button>
    </div>
  </div>
</header>
<?php endif; ?>

<div class="toast-stack" id="toasts" aria-live="polite">
  <?php foreach (take_flashes() as $f): ?>
    <div class="toast toast-<?= e($f['type']) ?> is-flash"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
</div>

<main id="main" class="<?= e($o['main_class'] ?? 'page') ?>">
<?php
}

function page_end(array $o = []): void
{
    $user = current_user();
    $bare = !empty($o['bare']);
    ?>
</main>

<?php if (!$bare): ?>
<nav class="tabbar" aria-label="Main">
  <a href="<?= e(url('index.php#home')) ?>" data-tab="home"><i class="fa-solid fa-heart"></i><span>Home</span></a>
  <a href="<?= e(url('index.php#feed')) ?>" data-tab="feed"><i class="fa-solid fa-comment-dots"></i><span>Feed</span></a>
  <a href="<?= e(url($user ? 'upload.php' : 'login/login.php')) ?>" class="tabbar-plus" aria-label="Upload photos"><i class="fa-solid fa-plus"></i></a>
  <a href="<?= e(url('index.php#gallery')) ?>" data-tab="gallery"><i class="fa-solid fa-images"></i><span>Gallery</span></a>
  <button type="button" data-open-drawer><i class="fa-solid fa-bars"></i><span>More</span></button>
</nav>

<div class="drawer-scrim" data-close-drawer hidden></div>
<aside class="drawer" id="drawer" aria-label="Menu and settings" aria-hidden="true">
  <div class="drawer-head">
    <?php if ($user): ?>
      <a class="drawer-user" href="<?= e(url('login/profile.php')) ?>">
        <?= avatar_html($user, 'avatar avatar-md') ?>
        <span><strong><?= e($user['username']) ?></strong><small>View profile</small></span>
      </a>
    <?php else: ?>
      <div class="drawer-user"><span><strong>Hello, love 🤍</strong><small>Log in to post & save favorites</small></span></div>
    <?php endif; ?>
    <button class="icon-btn" type="button" data-close-drawer aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>

  <div class="drawer-body">
    <?php if (!$user): ?>
      <div class="drawer-auth">
        <a class="btn btn-accent btn-block" href="<?= e(url('login/login.php')) ?>">Log in</a>
        <?php if (cfg('allow_signup', true)): ?><a class="btn btn-ghost btn-block" href="<?= e(url('login/signup.php')) ?>">Create account</a><?php endif; ?>
      </div>
    <?php endif; ?>

    <p class="drawer-label">Go to</p>
    <ul class="drawer-links">
      <li><a href="<?= e(url('index.php#videos')) ?>" data-tab="videos"><i class="fa-solid fa-film"></i> Videos</a></li>
      <li><a href="<?= e(url('index.php#quiz')) ?>" data-tab="quiz"><i class="fa-solid fa-circle-question"></i> Relationship quiz</a></li>
      <li><a href="<?= e(url('html/message.php')) ?>"><i class="fa-solid fa-envelope-open-text"></i> Birthday letter</a></li>
      <li><a href="<?= e(url('html/Scrapbook.php')) ?>"><i class="fa-solid fa-book-open"></i> Birthday scrapbook</a></li>
      <li><a href="<?= e(url('html/concert.php')) ?>"><i class="fa-solid fa-music"></i> Concert date</a></li>
      <?php if ($user): ?>
        <li><a href="<?= e(url('html/favorites.php')) ?>"><i class="fa-solid fa-heart"></i> My favorites</a></li>
        <li><a href="<?= e(url('upload.php')) ?>"><i class="fa-solid fa-cloud-arrow-up"></i> Upload photos</a></li>
      <?php endif; ?>
      <?php if (is_admin()): ?>
        <li><a href="<?= e(url('tools/trash.php')) ?>"><i class="fa-regular fa-trash-can"></i> Trash (restore photos)</a></li>
        <li><a href="<?= e(url('tools/convert.php')) ?>"><i class="fa-solid fa-wand-magic-sparkles"></i> Speed up old photos</a></li>
      <?php endif; ?>
    </ul>

    <p class="drawer-label">Settings</p>
    <div class="setting-row">
      <span><i class="fa-solid fa-moon"></i> Dark mode</span>
      <label class="switch"><input type="checkbox" id="setDark"><span></span></label>
    </div>
    <div class="setting-row">
      <span><i class="fa-solid fa-music"></i> Soundtrack</span>
      <label class="switch"><input type="checkbox" id="setMusic"><span></span></label>
    </div>
    <div class="setting-row">
      <span><i class="fa-solid fa-hand-pointer"></i> Click sound</span>
      <label class="switch"><input type="checkbox" id="setClick"><span></span></label>
    </div>
    <div class="setting-col">
      <span><i class="fa-solid fa-palette"></i> Theme color</span>
      <div class="swatches" role="radiogroup" aria-label="Theme color">
        <?php foreach (ACCENTS as $k => [$hex, $name]): ?>
          <button type="button" class="swatch" data-accent="<?= e($k) ?>" style="--c:<?= e($hex) ?>" role="radio" aria-label="<?= e($name) ?>" title="<?= e($name) ?>"></button>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if ($user): ?>
      <a class="btn btn-ghost btn-block drawer-logout" href="<?= e(url('login/logout.php')) ?>"><i class="fa-solid fa-arrow-right-from-bracket"></i> Log out</a>
    <?php endif; ?>
  </div>
</aside>

<audio id="bgMusic" src="<?= e(url('sounds/song.mp3')) ?>" loop preload="none"></audio>
<audio id="clickSound" src="<?= e(url('sounds/click.ogg')) ?>" preload="none"></audio>
<?php endif; ?>

<div class="lightbox" id="lightbox" hidden aria-modal="true" role="dialog" aria-label="Photo viewer">
  <div class="lb-top">
    <span class="lb-count" id="lbCount"></span>
    <div class="lb-actions">
      <button type="button" class="lb-btn" id="lbFav" aria-label="Favorite" hidden><i class="fa-regular fa-heart"></i></button>
      <button type="button" class="lb-btn" id="lbDel" aria-label="Delete photo" hidden><i class="fa-regular fa-trash-can"></i></button>
      <a class="lb-btn" id="lbDownload" aria-label="Download" download><i class="fa-solid fa-download"></i></a>
      <button type="button" class="lb-btn" id="lbClose" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
    </div>
  </div>
  <button type="button" class="lb-nav lb-prev" id="lbPrev" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></button>
  <div class="lb-stage" id="lbStage"><img id="lbImg" alt=""></div>
  <button type="button" class="lb-nav lb-next" id="lbNext" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
</div>

<div class="modal" id="confirmModal" hidden role="dialog" aria-modal="true">
  <div class="modal-card">
    <h3 id="confirmTitle">Are you sure?</h3>
    <p id="confirmText"></p>
    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" id="confirmNo">Cancel</button>
      <button type="button" class="btn btn-danger" id="confirmYes">Delete</button>
    </div>
  </div>
</div>

<script>window.APP = <?= json_encode([
    'base'      => BASE,
    'csrf'      => csrf_token(),
    'loggedIn'  => (bool)$user,
    'isAdmin'   => is_admin(),
    'accents'   => array_map(function ($a) { return $a[0]; }, ACCENTS),
    'maxUpload' => max_upload_bytes(),
    'imgMax'    => (int)cfg('image_max_size', 2048),
    'thumbMax'  => (int)cfg('thumb_size', 480),
    'quality'   => (int)cfg('webp_quality', 82) / 100,
], JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="<?= e(asset('assets/app.js')) ?>"></script>
<?php foreach ($o['scripts'] ?? [] as $s): ?>
<script src="<?= e(asset($s)) ?>"></script>
<?php endforeach; ?>
<?= $o['inline'] ?? '' ?>
</body>
</html>
<?php
}