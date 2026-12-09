<?php
require_once 'config.php';
require_once __DIR__ . '/includes/donation_helpers.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$id = intval($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT d.*, u.email FROM donations d JOIN users u ON d.user_id = u.id
     WHERE d.id = ? AND d.user_id = ? AND d.payment_status = 'success'"
);
$stmt->execute([$id, $_SESSION['user_id']]);
$d = $stmt->fetch();
if (!$d) redirect('my_donations.php');

$paidAt = $d['paid_at']
    ? date('d M Y, g:i A', strtotime($d['paid_at']))
    : '—';

$pageTitle = 'Receipt ' . donationNo($d['id']);
$active    = 'donate';
require 'includes/header.php';
?>
<div class="container" style="padding:2rem 0">
  <div class="row no-print" style="justify-content:space-between;margin-bottom:1rem">
    <a href="my_donations.php">&larr; Back to donations</a>
    <a class="btn btn-primary" href="donation_receipt_pdf.php?id=<?= (int)$d['id'] ?>"><?= icon('download', 18) ?> Download PDF</a>
  </div>

  <article class="card invoice">
    <header class="invoice-head">
      <div>
        <span class="eyebrow">Donation receipt</span>
        <h1 style="margin:0"><?= e(donationNo($d['id'])) ?></h1>
        <p class="muted small" style="margin:.3rem 0 0">Received <?= e($paidAt) ?></p>
      </div>
      <div style="text-align:right">
        <strong><?= e(clubName()) ?></strong><br>
        <span class="badge badge-ok"><?= icon('check', 14) ?> Received</span>
      </div>
    </header>

    <div class="kv">
      <div>
        <small>Received from</small>
        <b><?= e($d['donor_name']) ?></b><br>
        <span class="muted small" style="word-break:break-all"><?= e($d['email']) ?></span>
      </div>
      <div>
        <small>Purpose</small>
        <b>Voluntary donation to <?= e(clubName()) ?></b>
      </div>
    </div>

    <div class="sum-row total">
      <span>Amount donated</span>
      <span>&#8377;<?= e(number_format($d['amount'], 2)) ?></span>
    </div>
    <p class="muted small" style="margin:.5rem 0 1rem"><?= e(amountInWords((float)$d['amount'])) ?></p>

    <div class="kv">
      <div><small>Payment ID</small><b style="word-break:break-all"><?= e($d['razorpay_payment_id']) ?></b></div>
      <div><small>Order ID</small><b style="word-break:break-all"><?= e($d['razorpay_order_id']) ?></b></div>
    </div>
    <?php if ($d['message']): ?>
      <p class="muted">Your message: &ldquo;<?= e($d['message']) ?>&rdquo;</p>
    <?php endif; ?>
    <div class="alert alert-info" style="margin:0">
      <?= icon('info', 18) ?><div>Thank you for supporting <?= e(clubName()) ?>.</div>
    </div>
  </article>
</div>
<?php require 'includes/footer.php'; ?>