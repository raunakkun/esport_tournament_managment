<?php
require_once 'config.php';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/donation_helpers.php';

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

use Dompdf\Dompdf;
use Dompdf\Options;

if (!isLoggedIn() || isAdmin()) redirect('login.php');

$id = intval($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT d.*, u.email FROM donations d JOIN users u ON d.user_id = u.id
                       WHERE d.id = ? AND d.user_id = ? AND d.payment_status = 'success'");
$stmt->execute([$id, $_SESSION['user_id']]);
$d = $stmt->fetch();
if (!$d) redirect('my_donations.php');

$no     = donationNo($d['id']);
$amount = (float)$d['amount'];
$words  = amountInWords($amount);
$money  = fn($v) => 'Rs. ' . number_format($v, 2);

ob_start();
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  @page { margin: 36px 40px; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
  table { width: 100%; border-collapse: collapse; }
  .muted { color: #6b7280; }
  .brand { font-size: 20px; font-weight: bold; color: #4f46e5; }
  .title { font-size: 24px; font-weight: bold; letter-spacing: 2px; text-align: right; }
  .stamp { display: inline-block; border: 2px solid #16a34a; color: #16a34a; padding: 3px 12px; font-weight: bold; font-size: 12px; margin-top: 6px; }
  .rule { border-top: 2px solid #4f46e5; margin: 14px 0; }
  .box td { vertical-align: top; padding: 4px 0; }
  .label { font-size: 9px; text-transform: uppercase; color: #6b7280; letter-spacing: 1px; }
  .items th { background: #4f46e5; color: #fff; text-align: left; padding: 8px; font-size: 10px; }
  .items td { padding: 9px 8px; border-bottom: 1px solid #e5e7eb; }
  .r { text-align: right; }
  .grand td { background: #eef2ff; font-weight: bold; font-size: 13px; padding: 9px 8px; }
  .thanks { margin-top: 24px; padding: 12px; background: #f9fafb; border-left: 3px solid #4f46e5; }
  .foot { margin-top: 30px; font-size: 9.5px; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 10px; }
</style>
</head>
<body>

<table>
  <tr>
    <td style="width:55%">
      <div class="brand"><?= e(clubName()) ?></div>
<div class="muted"><?= nl2br(e(clubAddress())) ?><br><?= e(clubEmail()) ?></div>
    </td>
    <td>
      <div class="title">DONATION RECEIPT</div>
      <div class="r"><span class="stamp">RECEIVED</span></div>
    </td>
  </tr>
</table>

<div class="rule"></div>

<table class="box">
  <tr>
    <td style="width:50%">
      <div class="label">Received from</div>
      <strong><?= e($d['donor_name']) ?></strong><br>
      <span class="muted"><?= e($d['email']) ?></span>
    </td>
    <td class="r">
      <div class="label">Receipt no.</div><strong><?= e($no) ?></strong><br>
      <div class="label" style="margin-top:6px">Date</div><?= e(date('d M Y, g:i A', strtotime($d['paid_at']))) ?><br>
      <div class="label" style="margin-top:6px">Payment method</div>Razorpay (Online)
    </td>
  </tr>
</table>

<br>

<table class="items">
  <thead>
    <tr><th style="width:6%">#</th><th>Description</th><th class="r" style="width:22%">Amount</th></tr>
  </thead>
  <tbody>
    <tr>
      <td>1</td>
      <td><strong>Voluntary donation</strong><br><span class="muted">Contribution to <?= e(CLUB_NAME) ?></span></td>
      <td class="r"><?= $money($amount) ?></td>
    </tr>
  </tbody>
</table>

<table style="margin-top:10px">
  <tr>
    <td style="width:50%; vertical-align:top">
      <div class="label">Amount in words</div>
      <strong><?= e($words) ?></strong>
    </td>
    <td>
      <table>
        <tr class="grand"><td>Total donated</td><td class="r"><?= $money($amount) ?></td></tr>
      </table>
    </td>
  </tr>
</table>

<br>
<table class="box">
  <tr>
    <td style="width:50%"><div class="label">Razorpay payment ID</div><?= e($d['razorpay_payment_id']) ?></td>
    <td><div class="label">Razorpay order ID</div><?= e($d['razorpay_order_id']) ?></td>
  </tr>
</table>

<?php if ($d['message']): ?>
<div class="thanks"><div class="label">Your message</div><?= nl2br(e($d['message'])) ?></div>
<?php endif; ?>

<div class="foot">
  Thank you for your generous support of <?= e(CLUB_NAME) ?>.<br>
  This is a computer-generated receipt and does not require a signature. This receipt does not by itself make the donation eligible for tax exemption.
</div>

</body>
</html>
<?php
$html = ob_get_clean();

$opts = new Options();
$opts->set('isRemoteEnabled', false);
$opts->set('defaultFont', 'DejaVu Sans');

$pdf = new Dompdf($opts);
$pdf->loadHtml($html, 'UTF-8');
$pdf->setPaper('A4', 'portrait');
$pdf->render();
$pdf->stream($no . '.pdf', ['Attachment' => true]);
exit;
