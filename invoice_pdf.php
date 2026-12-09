<?php
require_once 'config.php';
require_once __DIR__ . '/vendor/autoload.php';

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

use Dompdf\Dompdf;
use Dompdf\Options;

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

function inrWords(int $n): string {
    if ($n == 0) return 'Zero';
    $ones = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
    $tens = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    $two   = fn($x) => $x < 20 ? $ones[$x] : trim($tens[intdiv($x,10)] . ' ' . $ones[$x % 10]);
    $three = fn($x) => trim(($x >= 100 ? $ones[intdiv($x,100)] . ' Hundred ' : '') . $two($x % 100));
    $parts = [];
    foreach ([[10000000,'Crore'],[100000,'Lakh'],[1000,'Thousand']] as [$d,$l]) {
        if ($n >= $d) { $parts[] = $two(intdiv($n,$d)) . ' ' . $l; $n %= $d; }
    }
    if ($n > 0) $parts[] = $three($n);
    return implode(' ', $parts);
}

$invNo   = 'INV-' . str_pad($b['id'], 6, '0', STR_PAD_LEFT);
$total   = (float)$b['total_amount'];
$seats   = (int)$b['seats_booked'];
$rate    = (float)GST_RATE;
$taxable = $rate > 0 ? $total / (1 + $rate / 100) : $total;
$gst     = $total - $taxable;
$rupees  = (int)floor($total);
$paise   = (int)round(($total - $rupees) * 100);
$words   = inrWords($rupees) . ' Rupees' . ($paise ? ' and ' . inrWords($paise) . ' Paise' : '') . ' Only';
$money   = fn($v) => 'Rs. ' . number_format($v, 2);   // swap for '&#8377; ' if your font supports it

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
  .title { font-size: 26px; font-weight: bold; letter-spacing: 2px; text-align: right; }
  .paid { display: inline-block; border: 2px solid #16a34a; color: #16a34a; padding: 3px 12px; font-weight: bold; font-size: 12px; margin-top: 6px; }
  .rule { border-top: 2px solid #4f46e5; margin: 14px 0; }
  .box td { vertical-align: top; padding: 4px 0; }
  .label { font-size: 9px; text-transform: uppercase; color: #6b7280; letter-spacing: 1px; }
  .items th { background: #4f46e5; color: #fff; text-align: left; padding: 8px; font-size: 10px; }
  .items td { padding: 9px 8px; border-bottom: 1px solid #e5e7eb; }
  .r { text-align: right; }
  .totals td { padding: 5px 8px; }
  .grand td { background: #eef2ff; font-weight: bold; font-size: 13px; padding: 9px 8px; }
  .foot { margin-top: 30px; font-size: 9.5px; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 10px; }
</style>
</head>
<body>

<table>
  <tr>
    <td style="width:55%">
      <div class="brand"><?= e(CLUB_NAME) ?></div>
      <div class="muted"><?= nl2br(e(CLUB_ADDRESS)) ?><br><?= e(CLUB_EMAIL) ?>
      <?php if (CLUB_GSTIN): ?><br>GSTIN: <?= e(CLUB_GSTIN) ?><?php endif; ?></div>
    </td>
    <td>
      <div class="title"><?= $rate > 0 ? 'TAX INVOICE' : 'INVOICE' ?></div>
      <div class="r"><span class="paid">PAID</span></div>
    </td>
  </tr>
</table>

<div class="rule"></div>

<table class="box">
  <tr>
    <td style="width:35%">
      <div class="label">Billed to</div>
      <strong><?= e($b['full_name']) ?></strong><br>
      <span class="muted"><?= e($b['email']) ?></span>
    </td>
    <td style="width:35%">
      <div class="label">Event</div>
      <strong><?= e($b['title']) ?></strong><br>
      <span class="muted"><?= e(date('D, d M Y, g:i A', strtotime($b['event_date']))) ?></span><br>
      <span class="muted"><?= e($b['venue']) ?></span>
    </td>
    <td class="r">
      <div class="label">Invoice no.</div><strong><?= $invNo ?></strong><br>
      <div class="label" style="margin-top:6px">Invoice date</div><?= e(date('d M Y', strtotime($b['created_at']))) ?><br>
      <div class="label" style="margin-top:6px">Payment method</div>Razorpay (Online)
    </td>
  </tr>
</table>

<br>

<table class="items">
  <thead>
    <tr><th style="width:6%">#</th><th>Description</th><th class="r" style="width:10%">Seats</th><th class="r" style="width:18%">Rate</th><th class="r" style="width:18%">Amount</th></tr>
  </thead>
  <tbody>
    <tr>
      <td>1</td>
      <td><strong>Event ticket</strong><br><span class="muted"><?= e($b['title']) ?></span></td>
      <td class="r"><?= $seats ?></td>
      <td class="r"><?= $money($b['price']) ?></td>
      <td class="r"><?= $money($total) ?></td>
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
      <table class="totals">
        <?php if ($rate > 0): ?>
          <tr><td>Taxable value</td><td class="r"><?= $money($taxable) ?></td></tr>
          <tr><td>CGST @ <?= $rate / 2 ?>%</td><td class="r"><?= $money($gst / 2) ?></td></tr>
          <tr><td>SGST @ <?= $rate / 2 ?>%</td><td class="r"><?= $money($gst / 2) ?></td></tr>
        <?php else: ?>
          <tr><td>Subtotal</td><td class="r"><?= $money($total) ?></td></tr>
        <?php endif; ?>
        <tr class="grand"><td>Total paid</td><td class="r"><?= $money($total) ?></td></tr>
      </table>
    </td>
  </tr>
</table>

<br>
<table class="box">
  <tr>
    <td style="width:50%"><div class="label">Razorpay payment ID</div><?= e($b['razorpay_payment_id']) ?></td>
    <td><div class="label">Razorpay order ID</div><?= e($b['razorpay_order_id']) ?></td>
  </tr>
</table>

<div class="foot">
  Details on how to join this event will be sent to <?= e($b['email']) ?>.<br>
  This is a computer-generated invoice and does not require a signature.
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
$pdf->stream($invNo . '.pdf', ['Attachment' => true]);   // false = open in browser
exit;