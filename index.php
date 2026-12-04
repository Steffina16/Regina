<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/posts.php';

$user = current_user();

/* ---------- Numbers ---------- */
$albumCounts = [];
$totalPhotos = 0;
foreach (cfg('albums', []) as $key => $a) {
    $albumCounts[$key] = count(album_items($key));
    $totalPhotos += $albumCounts[$key];
}
$totalPhotos += count(list_media('albums/concert'));
$totalPosts = (int)db()->query('SELECT COUNT(*) FROM posts')->fetchColumn();

$myFavs = 0;
if ($user) {
    $st = db()->prepare('SELECT COUNT(*) FROM user_favorites WHERE user_id = ?');
    $st->execute([$user['id']]);
    $myFavs = (int)$st->fetchColumn();
}

$since = new DateTime(cfg('together_since', '2023-01-01'));
$diff  = $since->diff(new DateTime('today'));

/* ---------- Videos ---------- */
$videos = [];
foreach (list_media(cfg('videos_dir', 'albums/videos'), VIDEO_EXT) as $v) $videos[] = ['src' => $v['src'], 'title' => $v['name']];
foreach (list_media('albums/concert', VIDEO_EXT) as $v) $videos[] = ['src' => $v['src'], 'title' => 'Concert date 🎶'];
foreach (db()->query("SELECT media, content FROM posts WHERE media_type = 'video' AND media IS NOT NULL ORDER BY created_at DESC")->fetchAll() as $v) {
    if (is_file(fs($v['media']))) $videos[] = ['src' => normalize_path($v['media']), 'title' => $v['content'] ?: 'From the feed'];
}

/* ---------- Hero slideshow + recently added ---------- */
$heroPool = array_merge(album_items('couple'), album_items('solo'));
shuffle($heroPool);
$hero = array_slice($heroPool, 0, 8);

$recent = [];
try {
    $rows = db()->query('SELECT category, filename FROM pictures ORDER BY uploaded_at DESC, id DESC LIMIT 40')->fetchAll();
    foreach ($rows as $r) {
        $a = album($r['category']) ?: album(album_key_from_legacy($r['category']));
        if (!$a) continue;
        $path = webp_or($a['dir'] . '/' . $r['filename']);
        if (!is_file(fs($path)) || isset($recent[$path])) continue;
        $recent[$path] = ['src' => $path, 'thumb' => thumb_of($path)];
        if (count($recent) >= 12) break;
    }
} catch (Throwable $e) { /* table missing → just skip */ }
$recent = array_values($recent);

$posts = $user ? fetch_posts(100) : [];

page_start(cfg('site_name', 'Our Memories'), ['active' => 'home', 'page' => 'index', 'main_class' => 'page page-tabs']);
?>

<!-- =================== HOME =================== -->
<section class="tab-panel is-active" id="tab-home" data-panel="home">
  <div class="hero">
    <div class="hero-slides" id="heroSlides">
      <img class="hero-blur" id="heroBlur" alt="" aria-hidden="true">
      <?php foreach ($hero as $i => $h): ?>
        <img class="hero-slide<?= $i === 0 ? ' is-on' : '' ?>" <?= $i === 0 ? 'src' : 'data-src' ?>="<?= e(url($h['src'])) ?>" alt="" decoding="async">
      <?php endforeach; ?>
      <?php if (!$hero): ?><div class="hero-empty"></div><?php endif; ?>
    </div>
    <div class="hero-shade"></div>
    <div class="hero-copy">
      <p class="eyebrow">Since <?= e($since->format('F j, Y')) ?></p>
      <h1 class="hero-title">Our Memories</h1>
      <p class="hero-sub">This is where we can see the memories we've made 💖</p>
      <div class="together" aria-label="Time together">
        <div><strong><?= (int)$diff->y ?></strong><span><?= $diff->y === 1 ? 'year' : 'years' ?></span></div>
        <div><strong><?= (int)$diff->m ?></strong><span><?= $diff->m === 1 ? 'month' : 'months' ?></span></div>
        <div><strong><?= (int)$diff->d ?></strong><span><?= $diff->d === 1 ? 'day' : 'days' ?></span></div>
      </div>
      <div class="hero-cta">
        <a class="btn btn-accent" href="#gallery" data-tab="gallery"><i class="fa-solid fa-images"></i> Open gallery</a>
        <?php if ($user): ?>
          <a class="btn btn-glass" href="<?= e(url('upload.php')) ?>"><i class="fa-solid fa-plus"></i> Add photos</a>
        <?php else: ?>
          <a class="btn btn-glass" href="<?= e(url('login/login.php')) ?>"><i class="fa-solid fa-right-to-bracket"></i> Log in</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="stats">
    <a class="stat" href="#gallery" data-tab="gallery"><i class="fa-solid fa-camera-retro"></i><strong><?= number_format($totalPhotos) ?></strong><span>Photos</span></a>
    <a class="stat" href="#feed" data-tab="feed"><i class="fa-solid fa-comment-dots"></i><strong><?= number_format($totalPosts) ?></strong><span>Posts</span></a>
    <a class="stat" href="#videos" data-tab="videos"><i class="fa-solid fa-film"></i><strong><?= count($videos) ?></strong><span>Videos</span></a>
    <a class="stat" href="<?= e(url($user ? 'html/favorites.php' : 'login/login.php')) ?>"><i class="fa-solid fa-heart"></i><strong><?= $user ? $myFavs : '—' ?></strong><span>Favorites</span></a>
  </div>

  <?php if ($recent): ?>
  <div class="section-head">
    <h2>Recently added</h2>
    <a href="#gallery" data-tab="gallery" class="link">All albums <i class="fa-solid fa-arrow-right"></i></a>
  </div>
  <div class="strip" id="recentStrip">
    <?php foreach ($recent as $i => $r): ?>
      <button type="button" class="strip-item" data-index="<?= $i ?>">
        <img src="<?= e(url($r['thumb'])) ?>" alt="Recent photo <?= $i + 1 ?>" loading="lazy" decoding="async">
      </button>
    <?php endforeach; ?>
  </div>
  <script>window.RECENT = <?= json_encode(array_map(function ($r) { return ['src' => url($r['src'])]; }, $recent), JSON_UNESCAPED_SLASHES) ?>;</script>
  <?php endif; ?>

  <div class="section-head"><h2>Albums</h2></div>
  <div class="album-row">
    <?php foreach (cfg('albums', []) as $key => $a): ?>
      <a class="album-chip" href="<?= e(url('html/album.php?a=' . $key)) ?>">
        <span class="album-chip-img"><?php if ($c = album_cover($key)): ?><img src="<?= e(url($c)) ?>" alt="" loading="lazy"><?php endif; ?></span>
        <span><strong><?= e($a['label']) ?></strong><small><?= $albumCounts[$key] ?> photos</small></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<!-- =================== FEED =================== -->
<section class="tab-panel" id="tab-feed" data-panel="feed" hidden>
  <div class="narrow">
    <div class="section-head"><h2>Our little feed</h2></div>
    <?php if ($user): ?>
      <form class="composer card" id="composer" autocomplete="off">
        <div class="composer-top">
          <?= avatar_html($user, 'avatar avatar-md') ?>
          <textarea name="content" id="composerText" rows="1" maxlength="5000" placeholder="What's on your mind, <?= e($user['username']) ?>?"></textarea>
        </div>
        <div class="composer-preview" id="composerPreview" hidden>
          <div class="composer-preview-media"></div>
          <button type="button" class="icon-btn icon-btn-sm composer-remove" id="composerRemove" aria-label="Remove attachment"><i class="fa-solid fa-xmark"></i></button>
          <small class="composer-info" id="composerInfo"></small>
        </div>
        <div class="progress" id="composerProgress" hidden><span></span></div>
        <div class="composer-bar">
          <label class="chip-btn">
            <i class="fa-regular fa-image"></i> Photo / video
            <input type="file" id="composerFile" accept="image/*,video/mp4,video/webm,video/quicktime" hidden>
          </label>
          <button type="submit" class="btn btn-accent" id="composerSubmit"><i class="fa-solid fa-paper-plane"></i> Post</button>
        </div>
      </form>

      <div class="feed" id="feed">
        <?php foreach ($posts as $p) echo render_post($p, $user); ?>
        <div class="empty" id="feedEmpty" <?= $posts ? 'hidden' : '' ?>>
          <i class="fa-regular fa-comment-dots"></i>
          <h3>No posts yet</h3>
          <p>Write the first one above 💌</p>
        </div>
      </div>
    <?php else: ?>
      <div class="empty card">
        <i class="fa-solid fa-lock"></i>
        <h3>The feed is private</h3>
        <p>Log in to see and share posts.</p>
        <a class="btn btn-accent" href="<?= e(url('login/login.php')) ?>">Log in</a>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- =================== GALLERY =================== -->
<section class="tab-panel" id="tab-gallery" data-panel="gallery" hidden>
  <div class="section-head">
    <h2>Picture gallery</h2>
    <?php if ($user): ?><a class="btn btn-accent btn-sm" href="<?= e(url('upload.php')) ?>"><i class="fa-solid fa-cloud-arrow-up"></i> Upload</a><?php endif; ?>
  </div>
  <div class="album-grid">
    <a class="album-card" href="<?= e(url($user ? 'html/favorites.php' : 'login/login.php')) ?>">
      <img src="<?= e(url(thumb_of('albums/placeholder/favorite.jpg'))) ?>" alt="" loading="lazy" onerror="this.remove()">
      <span class="album-card-label"><strong>Favorites</strong><small><?= $user ? $myFavs . ' saved' : 'Log in to save' ?></small></span>
      <span class="album-card-badge"><i class="fa-solid fa-heart"></i></span>
    </a>
    <?php foreach (cfg('albums', []) as $key => $a): ?>
      <a class="album-card" href="<?= e(url('html/album.php?a=' . $key)) ?>">
        <?php if ($c = album_cover($key)): ?><img src="<?= e(url($c)) ?>" alt="" loading="lazy"><?php endif; ?>
        <span class="album-card-label"><strong><?= e($a['label']) ?></strong><small><?= $albumCounts[$key] ?> photos</small></span>
      </a>
    <?php endforeach; ?>
    <a class="album-card" href="<?= e(url('html/Scrapbook.php')) ?>">
      <img src="<?= e(url(thumb_of('albums/placeholder/123.jpg'))) ?>" alt="" loading="lazy" onerror="this.remove()">
      <span class="album-card-label"><strong>Birthday Scrapbook</strong><small>18th birthday</small></span>
      <span class="album-card-badge"><i class="fa-solid fa-cake-candles"></i></span>
    </a>
    <a class="album-card" href="<?= e(url('html/concert.php')) ?>">
      <img src="<?= e(url(thumb_of('albums/placeholder/inc.jpg'))) ?>" alt="" loading="lazy" onerror="this.remove()">
      <span class="album-card-label"><strong>Concert Date</strong><small>Music & memories</small></span>
      <span class="album-card-badge"><i class="fa-solid fa-music"></i></span>
    </a>
  </div>
</section>

<!-- =================== VIDEOS =================== -->
<section class="tab-panel" id="tab-videos" data-panel="videos" hidden>
  <div class="section-head"><h2>Special videos</h2></div>
  <?php if ($videos): ?>
    <div class="video-grid">
      <?php foreach ($videos as $v): ?>
        <figure class="video-card card">
          <video src="<?= e(url($v['src'])) ?>" controls playsinline preload="metadata"></video>
          <figcaption><?= e($v['title']) ?></figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty card">
      <i class="fa-solid fa-film"></i>
      <h3>No videos yet</h3>
      <p>Upload videos from the Upload page (choose “Videos”), or share one in the feed.</p>
    </div>
  <?php endif; ?>
</section>

<!-- =================== QUIZ =================== -->
<section class="tab-panel" id="tab-quiz" data-panel="quiz" hidden>
  <div class="narrow">
    <div class="quiz card" id="quiz">
      <div class="quiz-intro" id="quizIntro">
        <span class="quiz-emoji">💘</span>
        <h2>Our Relationship Quiz</h2>
        <p>Test kung gaano mo ako kamahal.</p>
        <button type="button" class="btn btn-accent" id="quizStart">Start quiz</button>
      </div>
      <div class="quiz-body" id="quizBody" hidden>
        <div class="quiz-progress"><span id="quizBar"></span></div>
        <p class="quiz-step" id="quizStep"></p>
        <h3 class="quiz-q" id="quizQ"></h3>
        <div class="quiz-answers" id="quizAnswers"></div>
      </div>
      <div class="quiz-result" id="quizResult" hidden></div>
    </div>
  </div>
</section>

<?php page_end(['scripts' => ['assets/imagetools.js', 'assets/home.js']]); ?>