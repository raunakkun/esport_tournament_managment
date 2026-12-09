<?php
require_once 'config.php';
require_once 'includes/event_results.php';

$events = fetchPastEvents($pdo);
$winnersMap = getWinnersForEvents($pdo, array_column($events, 'id'));
$announcedCount = count(array_filter($events, fn($ev) => !empty($ev['winner_announced_at'])));

$pageTitle = 'Past events'; $active = 'past';
require 'includes/header.php';
resultsCss();
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Results</span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)">Past <span class="grad-text">events</span></h1>
    <p class="muted"><?= count($events) ?> completed &middot; <?= $announcedCount ?> with winners announced</p>
  </div>
</section>

<section class="section" style="padding-top:1.5rem">
  <div class="container">
    <?php if (!$events): ?>
      <div class="empty">No past events yet. Check back after our first tournament.</div>
    <?php else: ?>
      <div class="grid"><?= pastEventCards($events, $winnersMap) ?></div>
    <?php endif; ?>
    <p style="margin-top:2rem"><a href="<?= isLoggedIn() && !isAdmin() ? 'dashboard.php' : 'index.php' ?>">&larr; Back</a></p>
  </div>
</section>
<?php require 'includes/footer.php'; ?>