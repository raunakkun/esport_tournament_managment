<?php
require_once 'config.php';
require_once 'includes/event_results.php';
require_once 'includes/notify.php';
require_once 'includes/polls.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
if (!$user) redirect('logout.php');

$events = fetchUpcomingEvents($pdo);
$pastEvents = fetchPastEvents($pdo, 3);
$pastWinners = getWinnersForEvents($pdo, array_column($pastEvents, 'id'));

$stmt = $pdo->prepare("
    SELECT b.*, e.title, e.event_date, e.venue
    FROM bookings b
    JOIN events e ON b.event_id = e.id
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$bookings = $stmt->fetchAll();

$unreadNotes = notifyList($pdo, (int)$_SESSION['user_id'], 3, 0, true);
$unreadTotal = notifyUnreadCount($pdo, (int)$_SESSION['user_id']);

$openPolls = pollsReady($pdo) ? pollOpenForUser($pdo, (int)$_SESSION['user_id'], 3) : [];

$pageTitle = 'Dashboard'; $active = 'dashboard';
require 'includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Player dashboard</span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)">Welcome, <span class="grad-text"><?= e($user['full_name']) ?></span></h1>
  </div>
</section>

<div class="container">
  <?php if (!$user['is_verified']): ?>
    <div class="alert alert-warn">
      <?= icon('alert', 20) ?>
      <div>
        <strong>Account not verified</strong> - deadline: <?= e($user['verification_deadline']) ?>
        <?php if ($user['verification_type'] === 'email'): ?>
          <p>A 6-digit code is emailed to your JMI address. <a href="verify_otp.php"><strong>Verify now</strong></a></p>
        <?php else: ?>
          <p>Your ID card photo is pending admin approval.</p>
        <?php endif; ?>
        <p class="small">Unverified accounts are deleted automatically after 48 hours.</p>
      </div>
    </div>
  <?php else: ?>
    <div class="alert alert-ok"><?= icon('shield', 20) ?><div>Verified account. You are cleared to book events.</div></div>
  <?php endif; ?>
  <?php if ($unreadNotes): ?>
    <div class="nt-bar" style="margin-top:1.25rem">
      <strong>New notifications (<?= $unreadTotal ?>)</strong>
      <a class="btn btn-ghost btn-sm" href="notifications.php">View all <?= icon('arrow', 16) ?></a>
    </div>
    <div class="nt-list"><?php foreach ($unreadNotes as $n) echo notifyCard($n); ?></div>
  <?php endif; ?>
  <?php if ($openPolls && $user['is_verified']): ?>
    <div class="nt-bar" style="margin-top:1.25rem">
      <strong>Polls waiting for your vote (<?= count($openPolls) ?>)</strong>
      <a class="btn btn-ghost btn-sm" href="polls.php">All polls <?= icon('arrow', 16) ?></a>
    </div>
    <div style="display:grid;gap:.5rem;margin-top:.5rem">
      <?php foreach ($openPolls as $op): ?>
        <a href="polls.php?id=<?= (int)$op['id'] ?>" style="display:block;padding:.75rem 1rem;border-radius:10px;border:1px solid rgba(128,128,160,.35);color:inherit;text-decoration:none"><?= e($op['question']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<section class="section" style="padding-top:1.5rem">
  <div class="container">
    <div class="section-head"><div><span class="eyebrow">Open for booking</span><h2>Upcoming events</h2></div></div>
    <?php if (!$events): ?>
      <div class="empty">No upcoming events right now. Watch Discord for announcements.</div>
    <?php else: ?>
      <div class="grid"><?php foreach ($events as $i => $ev) echo eventCard($ev, $i); ?></div>
    <?php endif; ?>
  </div>
</section>

<section class="section" style="padding-top:0">
  <div class="container">
    <div class="section-head">
      <div><span class="eyebrow">Results</span><h2>Past events</h2></div>
      <?php if ($pastEvents): ?><a class="btn btn-ghost btn-sm" href="past_events.php">View all <?= icon('arrow', 16) ?></a><?php endif; ?>
    </div>
    <?php resultsCss(); ?>
    <?php if (!$pastEvents): ?>
      <div class="empty">No past events yet.</div>
    <?php else: ?>
      <div class="grid"><?= pastEventCards($pastEvents, $pastWinners) ?></div>
    <?php endif; ?>
  </div>
</section>

<section class="section" style="padding-top:0">
  <div class="container">
    <div class="section-head">
      <div><span class="eyebrow">History</span><h2>Recent bookings</h2></div>
      <?php if ($bookings): ?><a class="btn btn-ghost btn-sm" href="my_bookings.php">View all <?= icon('arrow', 16) ?></a><?php endif; ?>
    </div>
    <?php if (!$bookings): ?>
      <div class="empty">No bookings yet. Pick an event above and grab a seat.</div>
    <?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Event</th><th>Date</th><th>Seats</th><th>Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($bookings, 0, 5) as $b): ?>
          <tr>
            <td><strong><?= e($b['title']) ?></strong></td>
            <td><?= e($b['event_date']) ?></td>
            <td><?= (int)$b['seats_booked'] ?></td>
            <td>&#8377;<?= e($b['total_amount']) ?></td>
            <td><?= payBadge($b['payment_status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </div>
</section>
<?php require 'includes/footer.php'; ?>