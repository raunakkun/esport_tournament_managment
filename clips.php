<?php
require_once 'config.php';
require_once 'includes/club_config.php';
$clips = fetchClips($pdo, 60);
$games = $clips ? array_values(array_unique(array_column($clips, 'game'))) : [];
sort($games);
$pageTitle = 'Clips'; $active = 'clips';
require 'includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Highlight reel</span>
    <h1 style="font-size:clamp(2rem,5vw,3.2rem)">Awesome <span class="grad-text">clips</span></h1>
    <p class="lead">Aces, clutches and chaos from our players. Tap any clip to watch it here.</p>
  </div>
</section>

<section class="section" style="padding-top:1rem">
  <div class="container">
    <?php if ($clips === null): ?>
      <div class="alert alert-warn"><?= icon('alert', 18) ?><div>Clips are not set up yet. Run <code>migration_clips.sql</code> on your database.</div></div>
    <?php elseif (!$clips): ?>
      <div class="empty">No clips yet. Share yours on Discord and we will feature it here.<br><br>
        <a class="btn btn-discord" href="join.php"><?= icon('discord', 18) ?> Join Discord</a></div>
    <?php else: ?>
      <div class="section-head" style="margin-bottom:1rem">
        <div class="chips" role="group" aria-label="Filter clips by game" style="margin:0">
          <button class="chip" type="button" data-filter="all" aria-pressed="true">All games</button>
          <?php foreach ($games as $g): ?><button class="chip" type="button" data-filter="<?= e($g) ?>" aria-pressed="false"><?= e($g) ?></button><?php endforeach; ?>
        </div>
        <span class="muted small" id="clipCount" aria-live="polite"><?= count($clips) ?> <?= count($clips) === 1 ? 'clip' : 'clips' ?></span>
      </div>
      <div class="grid"><?php foreach ($clips as $i => $c) echo clipCard($c, $i % 6); ?></div>
    <?php endif; ?>
  </div>
</section>

<?php if ($clips): ?>
<dialog id="player" aria-label="Clip player">
  <div class="player-bar"><h3 data-player-title></h3><button class="icon-btn" type="button" data-close aria-label="Close player"><?= icon('close', 20) ?></button></div>
  <div class="player-frame"><iframe title="Clip player" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
</dialog>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
