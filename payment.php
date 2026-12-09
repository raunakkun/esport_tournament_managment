<?php
require_once 'config.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');
if (!isset($_SESSION['pending_booking'])) redirect('dashboard.php');

// Double-check verification & duplicate booking
$pb = $_SESSION['pending_booking'];
$stmt = $pdo->prepare("SELECT is_verified FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$u = $stmt->fetch();
if (!$u || !$u['is_verified']) {
    unset($_SESSION['pending_booking']);
    redirect('dashboard.php');
}

// Booking must still be pending
$stmt = $pdo->prepare("SELECT payment_status FROM bookings WHERE id = ? AND user_id = ?");
$stmt->execute([$pb['booking_id'], $_SESSION['user_id']]);
$bk = $stmt->fetch();
if (!$bk || $bk['payment_status'] !== 'pending') {
    unset($_SESSION['pending_booking']);
    redirect('dashboard.php');
}

$pageTitle = 'Payment'; $active = '';
require 'includes/header.php';
?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<div class="container auth">
  <div class="card auth-card" style="text-align:center">
    <span class="eyebrow">Step 2 of 2</span>
    <h1>Complete payment</h1>
    <div class="sum-row"><span class="muted">Seats</span><span><?= (int)$pb['seats'] ?></span></div>
    <div class="sum-row total"><span>Amount</span><span>&#8377;<?= e($pb['amount']) ?></span></div>
    <button id="payBtn" class="btn btn-primary btn-block btn-lg" type="button" style="margin-top:1.2rem"><?= icon('card', 20) ?> Pay now</button>
    <p id="status" class="muted" role="status" aria-live="polite" style="margin:1rem 0 0"></p>
    <p class="muted small" style="margin:.5rem 0 0">Secured by Razorpay</p>
  </div>
</div>
<script>
var statusEl = document.getElementById('status');
var options = {
    "key": <?= json_encode(RAZORPAY_KEY_ID) ?>,
    "amount": <?= (int)round($pb['amount'] * 100) ?>,
    "currency": "INR",
    "name": <?= json_encode(CLUB_NAME) ?>,
    "description": "Seats: <?= (int)$pb['seats'] ?>",
    "order_id": <?= json_encode($pb['order_id']) ?>,
    "handler": function (response) {
        statusEl.innerText = 'Verifying payment...';
        fetch('verify_payment.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                razorpay_payment_id: response.razorpay_payment_id,
                razorpay_order_id: response.razorpay_order_id,
                razorpay_signature: response.razorpay_signature
            })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.success) {
                statusEl.innerText = 'Payment successful! Redirecting...';
                window.location = 'dashboard.php';
            } else {
                statusEl.innerText = 'Payment failed: ' + data.message;
            }
        })
        .catch(function () { statusEl.innerText = 'Could not verify the payment. Check My Bookings before retrying.'; });
    },
    "modal": { "ondismiss": function () { statusEl.innerText = 'Payment window closed. You can try again.'; } },
    "theme": {"color": "#7c3aed"}
};
document.getElementById('payBtn').onclick = function () { new Razorpay(options).open(); };
</script>
<?php require 'includes/footer.php'; ?>
