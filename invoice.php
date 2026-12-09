<?php
require_once 'config.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$id = intval($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT b.*, e.title, e.event_date, e.venue, e.price, u.full_name, u.email
    FROM bookings b
    JOIN events e ON b.event_id = e.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = ? AND b.user_id = ? AND b.payment_status = 'success'
");
$stmt->execute([$id, $_SESSION['user_id']]);
$b = $stmt->fetch();
if (!$b) redirect('my_bookings.php');

$pageTitle = 'Invoice INV-' . str_pad($b['id'], 6, '0', STR_PAD_LEFT); $active = 'bookings';
require 'includes/header.php';
?>
<div class="container" style="padding:2rem 0">
  <div class="row no-print" style="justify-content:space-between;margin-bottom:1rem">
    <a href="my_bookings.php">&larr; Back to bookings</a>
    <a class="btn btn-primary" href="invoice_pdf.php?id=<?= (int)$b['id'] ?>"><?= icon('download', 18) ?> Download PDF</a>
  </div>

  <article class="card invoice">
    <header class="invoice-head">
      <div>
        <span class="eyebrow">Invoice</span>
        <h1 style="margin:0">INV-<?= str_pad($b['id'], 6, '0', STR_PAD_LEFT) ?></h1>
        <p class="muted small" style="margin:.3rem 0 0">Issued <?= e(date('d M Y, g:i A', strtotime($b['created_at']))) ?></p>
      </div>
      <div style="text-align:right">
        <strong><?= e(CLUB_NAME) ?></strong><br>
        <span class="badge badge-ok"><?= icon('check', 14) ?> Paid</span>
      </div>
    </header>

    <div class="kv">
      <div><small>Billed to</small><b><?= e($b['full_name']) ?></b><br><span class="muted small" style="word-break:break-all"><?= e($b['email']) ?></span></div>
      <div><small>Event</small><b><?= e($b['title']) ?></b><br><span class="muted small"><?= e(date('D, d M Y · g:i A', strtotime($b['event_date']))) ?></span></div>
      <div><small>Venue</small><b><?= e($b['venue']) ?></b></div>
    </div>

    <div class="table-wrap"><table class="table" style="min-width:480px">
      <thead><tr><th>Description</th><th>Seats</th><th>Price</th><th>Amount</th></tr></thead>
      <tbody><tr>
        <td>Event seat: <?= e($b['title']) ?></td>
        <td><?= (int)$b['seats_booked'] ?></td>
        <td>&#8377;<?= e(number_format($b['price'], 2)) ?></td>
        <td>&#8377;<?= e(number_format($b['total_amount'], 2)) ?></td>
      </tr></tbody>
    </table></div>
    <div class="sum-row total"><span>Total paid</span><span>&#8377;<?= e(number_format($b['total_amount'], 2)) ?></span></div>

    <div class="kv">
      <div><small>Payment ID</small><b style="word-break:break-all"><?= e($b['razorpay_payment_id']) ?></b></div>
      <div><small>Order ID</small><b style="word-break:break-all"><?= e($b['razorpay_order_id']) ?></b></div>
    </div>
    <div class="alert alert-info" style="margin:0"><?= icon('info', 18) ?><div>Details on how to join this event will be sent to <strong><?= e($b['email']) ?></strong>.</div></div>
  </article>
</div>
<?php require 'includes/footer.php'; ?>