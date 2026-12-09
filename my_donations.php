<?php
require_once 'config.php';
require_once __DIR__ . '/includes/donation_helpers.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$stmt = $pdo->prepare("SELECT * FROM donations WHERE user_id = ? AND payment_status = 'success' ORDER BY paid_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$rows = $stmt->fetchAll();
$sum = array_sum(array_column($rows, 'amount'));

$pageTitle = 'My Donations'; $active = 'donate';
require 'includes/header.php';
?>
<div class="container" style="padding:2rem 0">
  <div class="row" style="justify-content:space-between;align-items:center;margin-bottom:1rem">
    <div>
      <h1 style="margin:0">My donations</h1>
      <p class="muted" style="margin:.3rem 0 0">Total given: <strong>&#8377;<?= e(number_format($sum, 2)) ?></strong></p>
    </div>
    <a class="btn btn-primary" href="donate.php"><?= icon('heart', 18) ?> Donate</a>
  </div>

  <?php if (!$rows): ?>
    <div class="card" style="padding:1.5rem"><p class="muted" style="margin:0">No donations yet.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table" style="min-width:520px">
    <thead><tr><th>Receipt</th><th>Date</th><th>Amount</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e(donationNo($r['id'])) ?></td>
        <td><?= e(date('d M Y', strtotime($r['paid_at']))) ?></td>
        <td>&#8377;<?= e(number_format($r['amount'], 2)) ?></td>
        <td>
          <a href="donation_receipt.php?id=<?= (int)$r['id'] ?>">View</a> &middot;
          <a href="donation_receipt_pdf.php?id=<?= (int)$r['id'] ?>">PDF</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>
