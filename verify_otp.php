<?php
require_once 'config.php';
require_once 'includes/otp.php';
require_once 'includes/registration_fee.php';   // REG_FEE_INR
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) redirect('logout.php');
if ($user['is_verified']) redirect('dashboard.php');
if ($user['verification_type'] === 'paid' && !empty($user['email_verified'])) redirect('pay_registration.php');

$error = '';
$success = '';
$isPaid  = $user['verification_type'] === 'paid';
$isEmail = in_array($user['verification_type'], ['email', 'paid'], true);   // both verify by emailed code
$where   = $isPaid ? 'your email' : 'your JMI email';

function reloadUser(PDO $pdo, int $id): array {
    $s = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $s->execute([$id]);
    return $s->fetch();
}

function jsonOut(array $data): void {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

$wantsJson = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

// Show a message saved before a redirect (so refresh never re-submits the form)
if (!empty($_SESSION['otp_flash'])) {
    [$type, $text] = $_SESSION['otp_flash'];
    if ($type === 'success') $success = $text; else $error = $text;
    unset($_SESSION['otp_flash']);
}

if ($isEmail) {

    // ---------- RESEND ----------
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend'])) {
        $r = sendOtp($pdo, $user);
        $user = reloadUser($pdo, (int) $user['id']);
        $ok = ($r === true);
        $msg = $ok ? 'A new code has been sent to ' . $where . '.' : $r;

        if ($wantsJson) {
            jsonOut(['ok' => $ok, 'message' => $msg, 'cooldown' => otpCooldownLeft($user)]);
        }
        $_SESSION['otp_flash'] = [$ok ? 'success' : 'error', $msg];
        redirect('verify_otp.php');
        exit;
    }

    // ---------- FIRST VISIT: send a code automatically ----------
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($user['otp_last_sent_at'])) {
        $r = sendOtp($pdo, $user);
        if ($r === true) $success = 'A verification code has been sent to ' . $where . '.';
        else $error = $r;
        $user = reloadUser($pdo, (int) $user['id']);
    }

    // ---------- VERIFY ----------
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['resend'])) {
        $r = checkOtp($pdo, $user, trim($_POST['otp'] ?? ''));
        if ($r === true) {
            if ($isPaid) {
                $success = 'Email verified! Taking you to the payment step...';
                header('Refresh: 2; URL=pay_registration.php');
            } else {
                $_SESSION['is_verified'] = 1;
                $success = 'Account verified successfully! Redirecting...';
                header('Refresh: 2; URL=dashboard.php');
                $user['is_verified'] = 1;
            }
        } else {
            $error = $r;
            $user = reloadUser($pdo, (int) $user['id']);
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = 'Your account is verified via ID card. Please wait for admin approval.';
}

$cooldown = $isEmail ? otpCooldownLeft($user) : 0;

$pageTitle = 'Verify account'; $active = '';
require 'includes/header.php';
?>
<div class="container auth">
  <div class="card auth-card">
    <span class="eyebrow">Almost there</span>
    <h1>Verify your account</h1>

    <?php if (!$isEmail): ?>
      <p class="muted">Your ID card is pending admin approval. You will be able to book as soon as it is approved.</p>
    <?php else: ?>
      <p class="muted">We emailed a 6-digit code to <strong><?= e(otpAddressFor($user) ?: ($user['jmi_email'] ?? '')) ?></strong>. It expires in <?= OTP_TTL_MINUTES ?> minutes.</p>
    <?php endif; ?>
    <div class="alert alert-warn"><?= icon('clock', 18) ?><div><strong>Verification deadline:</strong> <?= e($user['verification_deadline']) ?></div></div>
    <?php if ($isPaid): ?>
    <div class="alert alert-warn" role="note"><?= icon('alert', 18) ?><div><strong>Step 1 of 2.</strong> Verify your email, then pay the &#8377;<?= e(REG_FEE_INR) ?> registration fee. <strong>The fee is non-refundable</strong>, including if your account is not verified before the deadline.</div></div>
    <?php endif; ?>

    <div id="msgBox">
      <?php if ($error): ?><div class="alert alert-bad" role="alert"><?= icon('alert', 18) ?><div><?= e($error) ?></div></div><?php endif; ?>
      <?php if ($success): ?><div class="alert alert-ok" role="status"><?= icon('check', 18) ?><div><?= e($success) ?></div></div><?php endif; ?>
    </div>

    <?php if ($isEmail): ?>
    <form method="POST" id="otpForm" autocomplete="off">
      <span class="label" id="otpLabel">Secure code</span>
      <div class="otp-group" id="otpGroup" role="group" aria-labelledby="otpLabel">
        <input type="text" inputmode="numeric" maxlength="1" aria-label="Digit 1" autofocus>
        <input type="text" inputmode="numeric" maxlength="1" aria-label="Digit 2">
        <input type="text" inputmode="numeric" maxlength="1" aria-label="Digit 3">
        <span class="otp-sep" aria-hidden="true"></span>
        <input type="text" inputmode="numeric" maxlength="1" aria-label="Digit 4">
        <input type="text" inputmode="numeric" maxlength="1" aria-label="Digit 5">
        <input type="text" inputmode="numeric" maxlength="1" aria-label="Digit 6">
      </div>
      <input type="hidden" name="otp" id="otpHidden">
      <button type="submit" class="btn btn-primary btn-block" id="verifyBtn" disabled>Verify</button>
    </form>

    <form method="POST" id="resendForm" style="margin-top:.8rem">
      <input type="hidden" name="resend" value="1">
      <button type="submit" class="btn btn-block" id="resendBtn" <?= $cooldown > 0 ? 'disabled' : '' ?>>
        <?= $cooldown > 0 ? 'Resend code in ' . $cooldown . 's' : 'Resend code' ?>
      </button>
    </form>
    <?php endif; ?>

    <p style="margin:1.2rem 0 0;text-align:center"><a href="dashboard.php">&larr; Back to Dashboard</a></p>
  </div>
</div>
<script>
(function () {
  var inputs = Array.prototype.slice.call(document.querySelectorAll('#otpGroup input'));
  var hidden = document.getElementById('otpHidden'), btn = document.getElementById('verifyBtn'), form = document.getElementById('otpForm');
  var rb = document.getElementById('resendBtn'), rf = document.getElementById('resendForm'), box = document.getElementById('msgBox');
  var timer = null;

  // ---------- messages ----------
  function showMsg(ok, text) {
    box.innerHTML = '';
    var a = document.createElement('div');
    a.className = 'alert ' + (ok ? 'alert-ok' : 'alert-bad');
    a.setAttribute('role', ok ? 'status' : 'alert');
    var d = document.createElement('div');
    d.textContent = text;          // textContent = safe, no HTML injection
    a.appendChild(d);
    box.appendChild(a);
  }

  // ---------- resend countdown ----------
  function startCooldown(secs) {
    if (!rb) return;
    clearInterval(timer);
    var left = parseInt(secs, 10) || 0;
    if (left <= 0) { rb.disabled = false; rb.textContent = 'Resend code'; return; }
    rb.disabled = true;
    rb.textContent = 'Resend code in ' + left + 's';
    timer = setInterval(function () {
      left--;
      if (left <= 0) { clearInterval(timer); rb.disabled = false; rb.textContent = 'Resend code'; }
      else rb.textContent = 'Resend code in ' + left + 's';
    }, 1000);
  }
  startCooldown(<?= (int) $cooldown ?>);

  // ---------- resend without reloading the page ----------
  if (rf) {
    rf.addEventListener('submit', function (e) {
      if (!window.fetch) return;           // old browser: normal form post still works
      e.preventDefault();
      if (rb.disabled) return;
      rb.disabled = true;
      rb.textContent = 'Sending...';

      fetch('verify_otp.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'resend=1'
      })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        showMsg(d.ok, d.message);
        startCooldown(d.cooldown);
        if (d.ok) {                         // clear old digits, start fresh
          inputs.forEach(function (i) { i.value = ''; });
          sync();
          if (inputs[0]) inputs[0].focus();
        }
      })
      .catch(function () {
        // network/JSON problem: fall back to the normal form post
        rf.submit();
      });
    });
  }

  // ---------- OTP boxes ----------
  if (!inputs.length) return;
  function sync() { var c = inputs.map(function (i) { return i.value; }).join(''); hidden.value = c; btn.disabled = c.length !== 6; }
  function focusAt(i) { if (inputs[i]) inputs[i].focus(); }
  inputs.forEach(function (input, idx) {
    input.addEventListener('input', function (e) {
      var v = e.target.value.replace(/\D/g, ''); e.target.value = v.slice(-1);
      if (v) focusAt(idx + 1); sync();
    });
    input.addEventListener('paste', function (e) {
      e.preventDefault();
      var t = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6).split('');
      t.forEach(function (d, i) { if (inputs[i]) inputs[i].value = d; });
      focusAt(Math.min(t.length, inputs.length - 1)); sync();
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Backspace' && !e.target.value) { focusAt(idx - 1); if (inputs[idx - 1]) inputs[idx - 1].value = ''; sync(); }
      else if (e.key === 'ArrowLeft') { e.preventDefault(); focusAt(idx - 1); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); focusAt(idx + 1); }
    });
  });
  form.addEventListener('submit', function (e) { if (hidden.value.length !== 6) e.preventDefault(); });
  sync();
})();
</script>
<?php require 'includes/footer.php'; ?>