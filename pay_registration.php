<?php
require_once 'config.php';
require_once 'includes/registration_fee.php';
if (!defined('REG_FEE_SHOW_ERRORS')) define('REG_FEE_SHOW_ERRORS', false);   // safety net
if (!defined('REG_FEE_INR')) define('REG_FEE_INR', 20);
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$stmt = $pdo->prepare("SELECT id, is_verified, verification_type, email_verified FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) redirect('logout.php');
if ($user['is_verified']) redirect('dashboard.php');
if ($user['verification_type'] !== 'paid') redirect('verify_otp.php');
if (empty($user['email_verified'])) redirect('verify_otp.php');   // verify the email first

$error = '';
$orderId = '';

// --- Config sanity check: fail loudly instead of letting JS silently break ---
if (!defined('RAZORPAY_KEY_ID') || RAZORPAY_KEY_ID === '') {
    $error = 'Payment is not configured (RAZORPAY_KEY_ID missing in config.php). Please contact the club admin.';
} else {
    try {
        $orderId = regFeeGetOrCreate($pdo, (int) $user['id']);
        if ($orderId === '' || $orderId === null) {
            $error = 'Could not create a payment order. Please try again.';
        }
    } catch (Throwable $e) {
        error_log('[pay_registration] ' . $e->getMessage());
        $error = 'Could not start the payment. Please try again in a moment.'
               . (REG_FEE_SHOW_ERRORS ? ' (' . $e->getMessage() . ')' : '');
    }
}

$pageTitle = 'Registration fee'; $active = '';
require 'includes/header.php';
?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<div class="container auth">
  <div class="card auth-card" style="text-align:center">
    <span class="eyebrow">Last step</span>
    <h1>Registration fee</h1>
    <p class="muted">Students without a JMI email pay a one-time fee to unlock bookings.</p>
    <div class="sum-row total"><span>Amount</span><span>&#8377;<?= e(REG_FEE_INR) ?></span></div>
    <p class="muted small" style="margin:.8rem 0 0"><strong>Non-refundable.</strong> The fee is not refunded, even if your account is not verified before the deadline.</p>

    <?php if ($error): ?>
      <div class="alert alert-bad" role="alert" style="margin-top:1rem"><?= icon('alert', 18) ?><div><?= e($error) ?></div></div>
      <p style="margin:1rem 0 0"><a href="pay_registration.php">Reload page</a></p>
    <?php else: ?>
      <button id="payBtn" class="btn btn-primary btn-block btn-lg" type="button" style="margin-top:1.2rem"><?= icon('card', 20) ?> Pay &#8377;<?= e(REG_FEE_INR) ?></button>
    <?php endif; ?>

    <p id="status" class="muted" role="status" aria-live="polite" style="margin:1rem 0 0"></p>
    <p class="muted small" style="margin:.5rem 0 0">Secured by Razorpay</p>
    <p style="margin:1rem 0 0"><a href="dashboard.php">&larr; Back to Dashboard</a></p>
  </div>
</div>
<?php if (!$error): ?>
<script>
(function () {
  var statusEl = document.getElementById('status');
  var payBtn   = document.getElementById('payBtn');
  if (!payBtn) return;

  function setStatus(text) {
    if (statusEl) statusEl.innerText = text;
    // Also mirror to console for debugging
    try { console.log('[pay_registration] ' + text); } catch (e) {}
  }

  // Values injected from PHP — guaranteed non-empty because PHP validated them above.
  var rzpKey    = <?= json_encode(RAZORPAY_KEY_ID) ?>;
  var rzpAmount = <?= (int) round(REG_FEE_INR * 100) ?>;
  var rzpOrder  = <?= json_encode($orderId) ?>;
  var clubName  = <?= json_encode(CLUB_NAME) ?>;

  if (!rzpKey || !rzpOrder) {
    setStatus('Payment is not configured correctly. Please reload or contact support.');
    payBtn.disabled = true;
    return;
  }

  var options = {
    "key": rzpKey,
    "amount": rzpAmount,
    "currency": "INR",
    "name": clubName,
    "description": "Registration fee",
    "order_id": rzpOrder,
    "handler": function (response) {
      setStatus('Verifying payment...');
      fetch('verify_registration_payment.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
          razorpay_payment_id: response.razorpay_payment_id,
          razorpay_order_id:   response.razorpay_order_id,
          razorpay_signature:  response.razorpay_signature
        })
      })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.success) {
          setStatus('Payment successful! Redirecting...');
          window.location = 'dashboard.php';
        } else {
          setStatus('Payment failed: ' + (data && data.message ? data.message : 'unknown error'));
          // Stale order likely — let the user retry with a fresh one
          payBtn.disabled = false;
        }
      })
      .catch(function (err) {
        try { console.error(err); } catch (e) {}
        setStatus('Could not verify the payment. If money was deducted, your account unlocks automatically. Otherwise refresh and try again.');
      });
    },
    "modal": {
      "ondismiss": function () {
        setStatus('Payment window closed. You can try again.');
        payBtn.disabled = false;
      }
    },
    "theme": {"color": "#7c3aed"}
  };

  payBtn.addEventListener('click', function () {
    // 1) SDK loaded?
    if (typeof Razorpay === 'undefined') {
      setStatus('Payment SDK did not load (blocked by network/adblocker/CSP). Disable it and reload.');
      return;
    }
    // 2) Prevent double-click
    payBtn.disabled = true;
    setStatus('Opening payment window...');

    // 3) Open with error capture
    try {
      var rzp = new Razorpay(options);

      // Surface server-side failures (bad order_id, expired order, amount mismatch, etc.)
      rzp.on('payment.failed', function (resp) {
        var msg = (resp && resp.error && resp.error.description)
                    ? resp.error.description
                    : 'payment failed';
        setStatus('Payment failed: ' + msg);
        try { console.error('[Razorpay] payment.failed', resp); } catch (e) {}
        payBtn.disabled = false;
      });

      rzp.open();
    } catch (e) {
      setStatus('Could not open payment window: ' + (e && e.message ? e.message : 'unknown error'));
      try { console.error('[Razorpay] open() threw', e); } catch (err) {}
      payBtn.disabled = false;
    }
  });
})();
</script>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>