<?php
require_once 'config.php';
require_once __DIR__ . '/includes/ticket_helpers.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT b.*, e.title, e.event_date, e.venue, u.full_name
    FROM bookings b
    JOIN events e ON b.event_id = e.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = ? AND b.user_id = ? AND b.payment_status = 'success' AND b.booking_status = 'confirmed'
");
$stmt->execute([$id, $_SESSION['user_id']]);
$b = $stmt->fetch();
if (!$b) { http_response_code(404); exit('Ticket not found.'); }

$token = ticketToken((int)$b['id']);
$pageTitle = 'My Ticket'; $active = 'bookings';
require 'includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Entry pass</span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)">Your <span class="grad-text">ticket</span></h1>
  </div>
</section>
<div class="container" style="padding-bottom:2rem;max-width:460px;text-align:center">
  <div class="card" style="padding:1.5rem">
    <div id="qr" style="display:inline-block;background:#fff;padding:14px;border-radius:12px"></div>
    <h2 style="margin:1rem 0 .25rem"><?= e($b['title']) ?></h2>
    <p class="muted"><?= e($b['event_date']) ?> &middot; <?= e($b['venue']) ?></p>
    <p><strong><?= e($b['full_name']) ?></strong> &middot; <?= (int)$b['seats_booked'] ?> seat(s) &middot; Booking #<?= (int)$b['id'] ?></p>

    <div style="margin:1rem 0;padding:.75rem;border:1px dashed currentColor;border-radius:10px">
      <div class="muted small" style="margin-bottom:.35rem">Ticket code (use this if the QR doesn't scan)</div>
      <code id="tok" style="display:block;word-break:break-all;font-size:1rem;user-select:all"><?= e($token) ?></code>
      <button class="btn" id="cp" type="button" style="margin-top:.6rem">Copy code</button>
    </div>

    <p class="muted small">Show this QR or the code at the entrance. One scan checks you in.</p>
    <button class="btn btn-primary" id="dl" type="button">Download QR</button>
  </div>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
  var token = <?= json_encode($token) ?>;

  // QR (if the library fails to load, the text code above still works)
  try {
    new QRCode(document.getElementById('qr'), {text: token, width: 240, height: 240, correctLevel: QRCode.CorrectLevel.H});
  } catch (err) {
    document.getElementById('qr').style.display = 'none';
    document.getElementById('dl').style.display = 'none';
  }

  document.getElementById('dl').onclick = function () {
    var c = document.querySelector('#qr canvas');
    if (!c) return;
    var a = document.createElement('a');
    a.href = c.toDataURL('image/png'); a.download = 'ticket-<?= (int)$b['id'] ?>.png'; a.click();
  };

  document.getElementById('cp').onclick = function () {
    var btn = this;
    function done() { btn.textContent = 'Copied!'; setTimeout(function () { btn.textContent = 'Copy code'; }, 1500); }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(token).then(done);
    } else {
      var r = document.createRange(); r.selectNodeContents(document.getElementById('tok'));
      var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
      document.execCommand('copy'); done();
    }
  };
</script>
<?php require 'includes/footer.php'; ?>