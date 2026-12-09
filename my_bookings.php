<?php
require_once 'config.php';
require_once 'includes/ticket_release.php';
require_once 'includes/event_results.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$stmt = $pdo->prepare("
    SELECT b.*, e.title, e.event_date, e.venue, e.price,
           e.is_live, e.live_stream_url
    FROM bookings b
    JOIN events e ON b.event_id = e.id
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$bookings = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$myEmail = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT event_id FROM event_participants WHERE user_id = ? AND status = 'checked_in'");
$stmt->execute([$_SESSION['user_id']]);
$checkedIn = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));

$released = releasedEventIds($pdo);

$pageTitle = 'My Bookings'; $active = 'bookings';
require 'includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Tickets &amp; payments</span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)">My <span class="grad-text">bookings</span></h1>
  </div>
</section>
<div class="container" style="padding-bottom:2rem">
  <div class="alert alert-info"><?= icon('info', 18) ?><div>Details about joining each event will be sent to your registered email<?= $myEmail ? ' (<strong>' . e($myEmail) . '</strong>)' : '' ?> once your payment is confirmed. Your <strong>Ticket QR</strong> appears here once the organisers release tickets for the event; show it at the entrance to check in.</div></div>
  <?php if (!$bookings): ?>
    <div class="empty">You have no bookings yet.<br><br><a class="btn btn-primary" href="dashboard.php">Browse events</a></div>
  <?php else: ?>
    <div class="table-wrap"><table class="table" style="min-width:1100px">
      <thead><tr><th>ID</th><th>Event</th><th>Date</th><th>Venue</th><th>Seats</th><th>Amount</th><th>Payment</th><th>Payment ID</th><th>Booked on</th><th>Check-in</th><th>Ticket &amp; Invoice</th></tr></thead>
      <tbody>
      <?php foreach ($bookings as $b): ?>
        <?php $paid = ($b['payment_status'] === 'success' && ($b['booking_status'] ?? 'confirmed') === 'confirmed');
              $open = $released === null || isset($released[$b['event_id']]);
              $isLive = !empty($b['is_live']); ?>
        <tr>
          <td>#<?= (int)$b['id'] ?></td>
          <td><strong><?= e($b['title']) ?></strong><?= $isLive ? ' <span class="badge badge-danger">● LIVE</span>' : '' ?></td>
          <td><?= e($b['event_date']) ?></td>
          <td><?= e($b['venue']) ?></td>
          <td><?= (int)$b['seats_booked'] ?></td>
          <td>&#8377;<?= e($b['total_amount']) ?></td>
          <td><?= payBadge($b['payment_status']) ?></td>
          <td class="muted small"><?= e($b['razorpay_payment_id'] ?? '-') ?></td>
          <td class="muted small"><?= e($b['created_at']) ?></td>
          <td>
            <?php if (!$paid): ?><span class="muted small">-</span>
            <?php elseif (isset($checkedIn[$b['event_id']])): ?><span class="badge badge-success">Checked in</span>
            <?php else: ?><span class="muted small">Not yet</span><?php endif; ?>
          </td>
          <td>
            <?php if ($paid): ?>
              <?php if ($isLive && !empty($b['live_stream_url'])): ?>
                <a class="btn btn-primary btn-sm" href="<?= e($b['live_stream_url']) ?>" target="_blank" rel="noopener"><?= icon('play', 14) ?> Watch live</a>
              <?php elseif ($open): ?>
                <a class="btn btn-primary btn-sm" href="ticket.php?id=<?= (int)$b['id'] ?>">Ticket QR</a>
              <?php else: ?>
                <span class="badge">QR available soon</span>
              <?php endif; ?>
              <a class="btn btn-ghost btn-sm" href="invoice.php?id=<?= (int)$b['id'] ?>"><?= icon('download', 14) ?> Invoice</a>
            <?php elseif ($b['payment_status'] === 'success'): ?>
              <a class="btn btn-ghost btn-sm" href="invoice.php?id=<?= (int)$b['id'] ?>"><?= icon('download', 14) ?> Invoice</a>
            <?php else: ?><span class="muted small">-</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>