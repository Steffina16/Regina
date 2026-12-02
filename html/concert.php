<?php
require_once __DIR__ . '/../includes/layout.php';

$top = [
    ['concerttopleft.jpg', 'Couples together 💕'],
    ['concerttop.jpg',     'Wristbands ✨'],
];
$bottom = [
    ['concertbotleft.jpg',  'Foodie 🍽️❤️'],
    ['concertbot.jpg',      'Glowing wristbands everywhere 🌈'],
    ['concertbotright.jpg', 'Dinner date 💖'],
];
// every "concert-001", "concert-002"… photo in the folder (no more hard-coded count)
$slides = array_values(array_filter(list_media('albums/concert'), function ($m) {
    return stripos($m['name'], 'concert-') === 0;
}));
$video = list_media('albums/concert', VIDEO_EXT)[0]['src'] ?? null;

page_start('Concert Date', ['active' => 'gallery', 'page' => 'concert']);

function concert_photo(string $file, string $caption): void
{
    $path = webp_or('albums/concert/' . $file); ?>
    <figure class="snap">
      <button type="button" data-lightbox-src="<?= e(url($path)) ?>"><img src="<?= e(url(thumb_of($path))) ?>" alt="<?= e($caption) ?>" loading="lazy" decoding="async"></button>
      <figcaption><?= e($caption) ?></figcaption>
    </figure>
<?php }
?>
<div class="page-head">
  <a class="back" href="<?= e(url('index.php#gallery')) ?>"><i class="fa-solid fa-arrow-left"></i> Gallery</a>
  <h1 class="page-title">Our Concert Scrapbook <span class="emoji">🎶</span></h1>
  <p class="muted">A scrapbook of music & memories 💖</p>
</div>

<div class="concert" data-lightbox-group>
  <div class="snap-row">
    <?php foreach ($top as [$f, $c]) concert_photo($f, $c); ?>
    <?php if ($video): ?>
      <figure class="snap">
        <video src="<?= e(url($video)) ?>" controls muted playsinline preload="metadata"></video>
        <figcaption>Concert 🎶</figcaption>
      </figure>
    <?php endif; ?>
  </div>

  <?php if ($slides): ?>
  <div class="carousel card" id="carousel">
    <div class="carousel-track" id="carouselTrack">
      <?php foreach ($slides as $i => $s): ?>
        <button type="button" class="carousel-slide" data-lightbox-src="<?= e(url($s['src'])) ?>">
          <img <?= $i < 2 ? 'src' : 'loading="lazy" src' ?>="<?= e(url($s['src'])) ?>" alt="Concert photo <?= $i + 1 ?>" decoding="async">
        </button>
      <?php endforeach; ?>
    </div>
    <button type="button" class="carousel-nav prev" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></button>
    <button type="button" class="carousel-nav next" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
    <span class="carousel-count" id="carouselCount">1 / <?= count($slides) ?></span>
  </div>
  <?php endif; ?>

  <div class="snap-row">
    <?php foreach ($bottom as [$f, $c]) concert_photo($f, $c); ?>
  </div>
</div>

<?php page_end(['inline' => <<<'JS'
<script>
(function(){
  var track=document.getElementById('carouselTrack'); if(!track) return;
  var count=document.getElementById('carouselCount'), n=track.children.length;
  function idx(){return Math.round(track.scrollLeft/track.clientWidth);}
  function go(d){track.scrollTo({left:(idx()+d+n)%n*track.clientWidth,behavior:'smooth'});}
  document.querySelector('.carousel .prev').onclick=function(){go(-1)};
  document.querySelector('.carousel .next').onclick=function(){go(1)};
  track.addEventListener('scroll',function(){count.textContent=(idx()+1)+' / '+n;},{passive:true});
})();
</script>
JS]); ?>
