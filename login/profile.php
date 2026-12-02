<?php
require_once __DIR__ . '/../includes/layout.php';
$user = require_login();

$q = db()->prepare('SELECT COUNT(*) FROM posts WHERE user_id = ?');
$q->execute([$user['id']]);
$postCount = (int)$q->fetchColumn();
$q = db()->prepare('SELECT COUNT(*) FROM user_favorites WHERE user_id = ?');
$q->execute([$user['id']]);
$favCount = (int)$q->fetchColumn();

page_start('Profile', ['page' => 'profile']);
?>
<div class="narrow">
  <div class="profile card">
    <?= avatar_html($user, 'avatar avatar-xl') ?>
    <h1><?= e($user['username']) ?></h1>
    <p class="muted"><?= e($user['email']) ?></p>
    <?php if (!empty($user['created_at'])): ?>
      <p class="muted small">Member since <?= e(date('F Y', strtotime($user['created_at']))) ?></p>
    <?php endif; ?>

    <div class="profile-stats">
      <a href="<?= e(url('index.php#feed')) ?>"><strong><?= $postCount ?></strong><span>Posts</span></a>
      <a href="<?= e(url('html/favorites.php')) ?>"><strong><?= $favCount ?></strong><span>Favorites</span></a>
    </div>

    <div class="profile-actions">
      <a class="btn btn-accent" href="<?= e(url('login/edit_profile.php')) ?>"><i class="fa-solid fa-pen"></i> Edit profile</a>
      <a class="btn btn-ghost" href="<?= e(url('login/logout.php')) ?>"><i class="fa-solid fa-arrow-right-from-bracket"></i> Log out</a>
    </div>
  </div>
</div>
<?php page_end(); ?>
