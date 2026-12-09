<?php
require_once 'config.php';
require_once 'includes/club_config.php';
require_once 'includes/event_results.php';

$events = array_slice(fetchUpcomingEvents($pdo), 0, 6);
$pastEvents  = fetchPastEvents($pdo, 3);
$pastWinners = getWinnersForEvents($pdo, array_column($pastEvents, 'id'));
$clips  = fetchClips($pdo, 3, true) ?: (fetchClips($pdo, 3) ?: []);
$next   = $events[0] ?? null;
$liveEvents = array_values(array_filter($events, fn($ev) => eventIsLive($ev)));
$members = countOf($pdo, "SELECT COUNT(*) FROM users WHERE role='user' AND is_verified=1");
$evCount = countOf($pdo, "SELECT COUNT(*) FROM events");
$clipCnt = countOf($pdo, "SELECT COUNT(*) FROM clips");

$pageTitle = 'Home'; $active = 'home';
require 'includes/header.php';
resultsCss();
?>
<section class="hero">
  <div class="container">
    <div class="hero-grid">
      <div>
        <span class="pill"><span class="pulse"></span> Community is live</span>
        <h1>Level up with <span class="grad-text"><?= e(CLUB_NAME) ?></span></h1>
        <p class="lead"><?= e(CLUB_TAGLINE) ?> Book seats for tournaments and LAN nights, watch the best clips from our squads, and hang out with players on Discord.</p>
        <div class="hero-actions">
          <a class="btn btn-discord btn-lg" href="join.php"><?= icon('discord', 22) ?> Join our Discord</a>
          <a class="btn btn-ghost btn-lg" href="clips.php"><?= icon('play', 20) ?> Watch clips</a>
        </div>
      </div>

      <div class="glow-border">
        <div class="inner">
          <span class="eyebrow">Next match</span>
          <?php if ($next): $ts = strtotime($next['event_date']); $nextLocked = eventBlocksBooking($next); $nextLive = eventIsLive($next); ?>
            <h2 class="next-title"><?= e($next['title']) ?></h2>
            <ul class="meta-list">
              <li><?= icon('calendar', 16) ?> <?= date('l, d F · g:i A', $ts) ?></li>
              <li><?= icon('pin', 16) ?> <?= e($next['venue']) ?></li>
              <li><?= icon('ticket', 16) ?> <?= $nextLive ? '🔴 LIVE NOW' : ($nextLocked ? 'Bookings closed' : (int)$next['available_seats'] . ' of ' . (int)$next['total_seats'] . ' seats left') ?></li>
            </ul>
            <?php if ($nextLive && !empty($next['live_stream_url'])): ?>
              <a class="btn btn-primary btn-block" href="<?= e($next['live_stream_url']) ?>" target="_blank" rel="noopener"><?= icon('play', 18) ?> Watch live</a>
            <?php else: ?>
              <a class="btn btn-primary btn-block" href="event_details.php?id=<?= (int)$next['id'] ?>"><?= $nextLocked ? 'View event' : 'Reserve your seat' ?> <?= icon('arrow', 18) ?></a>
            <?php endif; ?>
          <?php else: ?>
            <h2 class="next-title">Nothing scheduled yet</h2>
            <p class="muted">New tournaments drop on Discord first. Join to get pinged the moment seats open.</p>
            <a class="btn btn-discord btn-block" href="join.php"><?= icon('discord', 20) ?> Get notified</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="stats">
      <div class="stat reveal"><b><?= $members ?></b><span>Verified members</span></div>
      <div class="stat reveal" style="--i:1"><b><?= $evCount ?></b><span>Events hosted</span></div>
      <div class="stat reveal" style="--i:2"><b><?= $clipCnt ?></b><span>Clips shared</span></div>
      <div class="stat reveal" style="--i:3"><b><?= count(GAMES) ?></b><span>Games we play</span></div>
    </div>
  </div>
</section>

<?php if ($liveEvents): ?>
<section class="section" style="padding-top:0">
  <div class="container">
    <?php foreach ($liveEvents as $lev): ?>
      <div class="alert alert-bad" style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap;padding:1rem 1.25rem;border-radius:12px;margin-bottom:.75rem">
        <span class="pill"><span class="pulse"></span> LIVE</span>
        <div style="flex:1;min-width:200px">
          <strong><?= e($lev['title']) ?></strong>
          <span class="muted small"> · <?= e($lev['venue']) ?></span>
        </div>
        <?php if (!empty($lev['live_stream_url'])): ?>
          <a class="btn btn-primary btn-sm" href="<?= e($lev['live_stream_url']) ?>" target="_blank" rel="noopener"><?= icon('play', 16) ?> Watch live</a>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm" href="event_details.php?id=<?= (int)$lev['id'] ?>">Event page</a>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="section" id="events">
  <div class="container">
    <div class="section-head">
      <div><span class="eyebrow">Tournaments &amp; meetups</span><h2>Upcoming events</h2></div>
      <a class="btn btn-ghost btn-sm" href="<?= isLoggedIn() ? 'dashboard.php' : 'login.php' ?>">Manage bookings <?= icon('arrow', 16) ?></a>
    </div>
    <?php if (!$events): ?>
      <div class="empty">No events scheduled yet. Check back soon or follow us on Discord.</div>
    <?php else: ?>
      <div class="grid"><?php foreach ($events as $i => $ev) echo eventCard($ev, $i); ?></div>
    <?php endif; ?>
  </div>
</section>

<?php if ($pastEvents): ?>
<section class="section" id="past-events" style="padding-top:0">
  <div class="container">
    <div class="section-head">
      <div><span class="eyebrow">Results</span><h2>Past events</h2></div>
      <a class="btn btn-ghost btn-sm" href="past_events.php">All past events <?= icon('arrow', 16) ?></a>
    </div>
    <div class="grid"><?= pastEventCards($pastEvents, $pastWinners) ?></div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="container">
    <div class="section-head"><div><span class="eyebrow">Our lineup</span><h2>What we play</h2></div></div>
    <div class="games reveal"><?php foreach (GAMES as $g): ?><span><?= e($g) ?></span><?php endforeach; ?></div>
  </div>
</section>

<?php if ($clips): ?>
<section class="section">
  <div class="container">
    <div class="section-head">
      <div><span class="eyebrow">Highlight reel</span><h2>Featured clips</h2></div>
      <a class="btn btn-ghost btn-sm" href="clips.php">All clips <?= icon('arrow', 16) ?></a>
    </div>
    <div class="grid"><?php foreach ($clips as $i => $c) echo clipCard($c, $i); ?></div>
  </div>
</section>
<dialog id="player" aria-label="Clip player">
  <div class="player-bar"><h3 data-player-title></h3><button class="icon-btn" type="button" data-close aria-label="Close player"><?= icon('close', 20) ?></button></div>
  <div class="player-frame"><iframe title="Clip player" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
</dialog>
<?php endif; ?>

<section class="section">
  <div class="container">
    <div class="cta-band reveal">
      <span class="eyebrow">Ready player one?</span>
      <h2>Your squad is waiting</h2>
      <p>Jump into voice channels, find teammates, and never miss a tournament announcement.</p>
      <div class="row" style="justify-content:center">
        <a class="btn btn-discord btn-lg" href="join.php"><?= icon('discord', 22) ?> Join Discord</a>
        <?php if (!isLoggedIn()): ?><a class="btn btn-ghost btn-lg" href="register.php">Create account</a><?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require 'includes/footer.php'; ?>