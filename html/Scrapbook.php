<?php
require_once __DIR__ . '/../includes/layout.php';

$photos = [
    ['Ourpicture-005.jpg', 'You + Me 💞',          ''],
    ['Ourpicture-001.jpg', 'My Muse.',             'tall'],
    ['Ourpicture-006.jpg', 'Mirror Shot.',         'wide'],
    ['Ourpicture-002.jpg', 'Coffee + talks ☕️',    ''],
    ['Ourpicture-003.jpg', 'Sangyup Night 🥓',      ''],
    ['Ourpicture-004.jpg', 'Happy Moments.',       ''],
    ['Ourpicture-007.jpg', 'New memory 💫',         ''],
    ['Ourpicture-008.jpg', 'Another moment 🌸',     ''],
    ['Ourpicture-009.jpg', 'Special day ✨',        ''],
];
$tilts = [-2, 1.5, -1, 2, -2, 1, -1, 1.5, 0.5];

page_start('Birthday Scrapbook', ['active' => 'gallery', 'page' => 'scrapbook', 'body_class' => 'paper']);
?>
<div class="page-head">
  <a class="back" href="<?= e(url('index.php#gallery')) ?>"><i class="fa-solid fa-arrow-left"></i> Gallery</a>
</div>

<header class="ribbon">
  <h1>Happy 18th Birthday, Regina! ✨</h1>
  <p>A little scrapbook of your birthday</p>
</header>

<section class="polaroids" data-lightbox-group>
  <?php foreach ($photos as $i => [$file, $caption, $size]):
      $path = webp_or('albums/Scrapbook/' . $file); ?>
    <figure class="polaroid <?= e($size) ?>" style="--tilt:<?= $tilts[$i] ?? 0 ?>deg">
      <span class="tape"></span>
      <button type="button" class="polaroid-img" data-lightbox-src="<?= e(url($path)) ?>">
        <img src="<?= e(url(thumb_of($path))) ?>" alt="<?= e($caption) ?>" loading="lazy" decoding="async">
      </button>
      <figcaption><?= e($caption) ?></figcaption>
    </figure>
  <?php endforeach; ?>
</section>

<section class="notes">
  <article class="note">
    <h3>Birthday Wish</h3>
    <p>I pray na maliban sa matupad wish mo, sana araw araw safe ka kayanin mo tungkulin mo, higit sa lahat mag stay ka sa pagiging iglesia ni cristo 💗</p>
    <div class="stickers"><span>🎂</span><span>💖</span><span>🌸</span></div>
  </article>
  <article class="note">
    <h3>Favorite Memory</h3>
    <p>Favorite moment ko siguro yung may kasalanan ako sayo pero nung pinakita ko lng toh gift ko sayo nawala nagalit mo saken tapos nag lalaro tayo ng 2 player games hehe</p>
    <div class="stickers"><span>🏸</span><span>🫶</span><span>📸</span></div>
  </article>
</section>

<p class="signoff">Made with love • and code</p>
<?php page_end(); ?>
