<?php
require_once 'config.php';
require_once 'includes/event_results.php';

$event_id = intval($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM events WHERE id = ?");
$stmt->execute([$event_id]);
$event = $stmt->fetch();

$pageTitle = $event ? $event['title'] : 'Event not found'; $active = '';
require 'includes/header.php';
resultsCss();

if (!$event): ?>
<div class="container auth"><div class="card auth-card" style="text-align:center">
  <h1>Event not found</h1><p class="muted">It may have been removed.</p>
  <a class="btn btn-primary" href="index.php">Back to Home</a>
</div></div>
<?php require 'includes/footer.php'; return; endif;

$ts = strtotime($event['event_date']);
$total = max(1, (int)$event['total_seats']);
$pct = (int)round(100 * ($total - (int)$event['available_seats']) / $total);

// Live + lock + winners
$live      = eventIsLive($event);
$locked    = eventIsLocked($event);
$completed = !empty($event['winner_announced_at']);   // results are final
$winners   = $completed ? getEventWinners($pdo, $event_id) : [];

// Work out what the booking panel should show.
// When the event is completed we don't render the booking aside at all.
$state = ($live || $locked) ? 'locked' : 'guest'; $u = null; $booked = false;
if (isAdmin()) {
    $state = 'admin';
} elseif (isLoggedIn()) {
    $stmt = $pdo->prepare("SELECT is_verified, verification_type FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $u = $stmt->fetch();
    $booked = hasBookedEvent($pdo, $_SESSION['user_id'], $event_id);
    if ($booked) $state = 'booked';
    elseif ($live || $locked || $completed) $state = 'locked';
    elseif (!$u || !$u['is_verified']) $state = 'unverified';
    elseif ($event['available_seats'] <= 0) $state = 'soldout';
    else $state = 'open';
}
?>
<div class="container" style="padding-top:2rem">
  <p><a href="<?= isLoggedIn() && !isAdmin() ? 'dashboard.php' : 'index.php' ?>">&larr; Back</a></p>

  <?php if ($completed): ?>
    <!-- ========== COMPLETED EVENT: no booking aside, full-width results ========== -->
    <div class="detail-banner" style="--h:<?= ((int)$event['id'] * 47) % 360 ?>"></div>
    <span class="eyebrow">Completed event</span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)"><?= e($event['title']) ?></h1>

    <div class="kv">
      <div><small>Date &amp; time</small><b><?= date('D, d M Y · g:i A', $ts) ?></b></div>
      <div><small>Venue</small><b><?= e($event['venue']) ?></b></div>
      <div><small>Price per seat</small><b><?= (float)$event['price'] > 0 ? '&#8377;' : '' ?><?= e(money($event['price'])) ?></b></div>
    </div>

    <?php echo renderWinners($winners, $event['result_note'] ?? null); ?>

    <div class="alert alert-info" style="margin-top:1.25rem;display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
      <?= icon('check', 18) ?>
      <div style="flex:1;min-width:200px">This event has finished. Winners and results are final.</div>
      <a class="btn btn-ghost btn-sm" href="past_events.php">See past events</a>
    </div>

    <h3 style="margin-top:2rem">About this event</h3>
    <p class="muted"><?= nl2br(e($event['description'])) ?></p>

  <?php else: ?>
    <!-- ========== ACTIVE / UPCOMING EVENT: original 2-column layout ========== -->
    <div class="split">
      <div>
        <div class="detail-banner" style="--h:<?= ((int)$event['id'] * 47) % 360 ?>"></div>
        <span class="eyebrow"><?php if ($live): ?>🔴 LIVE NOW<?php else: ?><?= $locked ? 'Bookings closed' : 'Event' ?><?php endif; ?></span>
        <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)"><?= e($event['title']) ?></h1>

        <?php if ($live): ?>
          <div class="alert alert-bad" style="margin-top:1rem;display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
            <?= icon('play', 20) ?>
            <div><strong>🔴 Tournament running live!</strong></div>
            <?php if (!empty($event['live_stream_url'])): ?>
              <a class="btn btn-primary btn-sm" href="<?= e($event['live_stream_url']) ?>" target="_blank" rel="noopener"><?= icon('play', 16) ?> Watch live</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="kv">
          <div><small>Date &amp; time</small><b><?= date('D, d M Y · g:i A', $ts) ?></b></div>
          <div><small>Venue</small><b><?= e($event['venue']) ?></b></div>
          <div><small>Price per seat</small><b><?= (float)$event['price'] > 0 ? '&#8377;' : '' ?><?= e(money($event['price'])) ?></b></div>
          <div><small>Seats</small><b><?= (int)$event['available_seats'] ?> / <?= (int)$event['total_seats'] ?> available</b></div>
        </div>
        <div class="meter" role="img" aria-label="<?= $pct ?>% of seats booked"><i style="width:<?= $pct ?>%"></i></div>
        <?php if ($locked && !$live): ?>
          <div class="alert alert-warn" style="margin-top:1.25rem"><?= icon('alert', 20) ?><div><strong>Bookings are closed for this event.</strong></div></div>
        <?php endif; ?>
        <h3 style="margin-top:2rem">About this event</h3>
        <p class="muted"><?= nl2br(e($event['description'])) ?></p>
      </div>

      <aside class="card" style="position:sticky;top:90px">
        <h3>Reserve your seat</h3>
        <?php if ($live): ?>
          <div class="alert alert-bad" style="margin-bottom:1rem">
            <?= icon('play', 18) ?>
            <div>
              <strong>🔴 Tournament running live!</strong>
              <p style="margin:.4rem 0 0">Bookings are closed while the event is live.</p>
              <?php if (!empty($event['live_stream_url'])): ?>
                <a class="btn btn-primary btn-block" style="margin-top:.75rem" href="<?= e($event['live_stream_url']) ?>" target="_blank" rel="noopener">
                  <?= icon('play', 18) ?> Watch live
                </a>
              <?php else: ?>
                <p style="margin:.4rem 0 0" class="muted small">Watch link coming soon.</p>
              <?php endif; ?>
            </div>
          </div>
          <a class="btn btn-ghost btn-block" href="past_events.php">See past events</a>
        <?php elseif ($state === 'admin'): ?>
          <div class="alert alert-info"><?= icon('info', 18) ?><div>Booking is disabled for admin accounts.</div></div>
          <a class="btn btn-ghost btn-block" href="admin.php?view=events">Manage in Admin Panel</a>
        <?php elseif ($state === 'locked'): ?>
          <div class="alert alert-bad"><?= icon('alert', 18) ?><div><strong>Bookings closed.</strong> This event is locked.</div></div>
          <a class="btn btn-ghost btn-block" href="past_events.php">See past events</a>
        <?php elseif ($state === 'guest'): ?>
          <p class="muted">Log in to book this event.</p>
          <a class="btn btn-primary btn-block" href="login.php">Login to book</a>
        <?php elseif ($state === 'booked'): ?>
          <div class="alert alert-ok"><?= icon('check', 18) ?><div><strong>You have already booked this event.</strong></div></div>
          <a class="btn btn-ghost btn-block" href="my_bookings.php">View booking</a>
        <?php elseif ($state === 'unverified'): ?>
          <div class="alert alert-warn"><?= icon('alert', 18) ?><div><strong>Account not verified.</strong>
            <p><?= ($u && $u['verification_type'] === 'email') ? 'Verify with your OTP to book.' : 'Your ID card is awaiting admin approval.' ?></p></div></div>
          <?php if ($u && $u['verification_type'] === 'email'): ?><a class="btn btn-primary btn-block" href="verify_otp.php">Verify via OTP</a><?php endif; ?>
        <?php elseif ($state === 'soldout'): ?>
          <div class="alert alert-bad"><?= icon('alert', 18) ?><div><strong>Sold out.</strong> Watch Discord for cancellations.</div></div>
        <?php else: ?>
          <div class="sum-row"><span class="muted">1 seat</span><span><?= (float)$event['price'] > 0 ? '&#8377;' : '' ?><?= e(money($event['price'])) ?></span></div>
          <p class="muted small">Each account can book one seat per event.</p>
          <a class="btn btn-primary btn-block btn-lg" href="book.php?event_id=<?= (int)$event['id'] ?>"><?= icon('ticket', 20) ?> Book now</a>
        <?php endif; ?>
      </aside>
    </div>
  <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>