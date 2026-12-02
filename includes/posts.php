<?php
require_once __DIR__ . '/bootstrap.php';

function fetch_posts(int $limit = 100): array
{
    $st = db()->prepare(
        'SELECT p.id, p.user_id, p.content, p.media, p.media_type, p.created_at, u.username, u.avatar
           FROM posts p JOIN users u ON u.id = p.user_id
          ORDER BY p.created_at DESC, p.id DESC
          LIMIT ' . (int)$limit
    );
    $st->execute();
    return $st->fetchAll();
}

function render_post(array $p, ?array $viewer): string
{
    $own  = $viewer && (int)$viewer['id'] === (int)$p['user_id'];
    $ts   = strtotime($p['created_at']);
    $user = ['username' => $p['username'], 'avatar' => $p['avatar']];
    ob_start(); ?>
<article class="post card" data-post-id="<?= (int)$p['id'] ?>">
  <header class="post-head">
    <?= avatar_html($user, 'avatar avatar-md') ?>
    <div class="post-meta">
      <strong><?= e($p['username']) ?></strong>
      <time datetime="<?= e(date('c', $ts)) ?>" title="<?= e(date('F j, Y g:i A', $ts)) ?>"><?= e(time_ago($p['created_at'])) ?></time>
    </div>
    <?php if ($own): ?>
      <div class="menu">
        <button type="button" class="icon-btn icon-btn-sm" data-menu aria-label="Post options"><i class="fa-solid fa-ellipsis"></i></button>
        <div class="menu-list" hidden>
          <button type="button" class="menu-item danger" data-delete-post="<?= (int)$p['id'] ?>"><i class="fa-regular fa-trash-can"></i> Delete post</button>
        </div>
      </div>
    <?php endif; ?>
  </header>
  <?php if (trim((string)$p['content']) !== ''): ?>
    <p class="post-text"><?= nl2br(e($p['content'])) ?></p>
  <?php endif; ?>
  <?php if (!empty($p['media'])):
      $media = normalize_path($p['media']);
      $isVideo = $p['media_type'] === 'video' || in_array(ext_of($media), VIDEO_EXT, true);
      if (is_file(fs($media)) || is_file(fs(stem_of($media) . '.webp'))):
        if ($isVideo): ?>
    <video class="post-media" src="<?= e(url($media)) ?>" controls playsinline preload="metadata"></video>
  <?php else: $src = webp_or($media); ?>
    <button type="button" class="post-photo" data-lightbox-src="<?= e(url($src)) ?>">
      <img src="<?= e(url($src)) ?>" alt="Photo shared by <?= e($p['username']) ?>" loading="lazy" decoding="async">
    </button>
  <?php endif; else: ?>
    <div class="post-missing"><i class="fa-regular fa-image"></i> Photo no longer available</div>
  <?php endif; endif; ?>
</article>
<?php
    return ob_get_clean();
}
