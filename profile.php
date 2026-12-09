<?php
require_once 'config.php';
require_once __DIR__ . '/includes/donation_helpers.php';
require_once __DIR__ . '/includes/registration_fee.php';
if (!isLoggedIn()) redirect('login.php');

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
if (!$user) redirect('logout.php');

$message = '';
$msgType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $full_name = trim(strip_tags($_POST['full_name']));
    if (!empty($full_name)) {
        $stmt = $pdo->prepare("UPDATE users SET full_name = ? WHERE id = ?");
        $stmt->execute([$full_name, $user['id']]);
        $_SESSION['full_name'] = $full_name;
        $message = 'Profile updated!';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current = $_POST['current_password'];
    $new = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];
    $msgType = 'bad';

    if (!password_verify($current, $user['password'])) {
        $message = 'Current password is incorrect';
    } elseif (strlen($new) < 6) {
        $message = 'New password must be at least 6 characters';
    } elseif ($new !== $confirm) {
        $message = 'New passwords do not match';
    } else {
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        $message = 'Password changed successfully!';
        $msgType = 'ok';
    }
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

$donations = []; $donTotal = 0.0;
if ($user['role'] !== 'admin') {
    $ds = $pdo->prepare("SELECT id, amount, paid_at FROM donations WHERE user_id = ? AND payment_status = 'success' ORDER BY paid_at DESC");
    $ds->execute([$user['id']]);
    $donations = $ds->fetchAll();
    $donTotal  = array_sum(array_column($donations, 'amount'));
}

$regPay = null;
if ($user['verification_type'] === 'paid') {
    // FIX: column is payment_status (not status), matching donations table
    $rs = $pdo->prepare("SELECT payment_status, amount, paid_at FROM registration_payments WHERE user_id = ? ORDER BY (payment_status = 'success') DESC, id DESC LIMIT 1");
    $rs->execute([$user['id']]);
    $regPay = $rs->fetch() ?: null;
}
$methodLabels = ['email' => 'JMI email', 'id_card' => 'ID card', 'paid' => 'Paid registration'];

$pageTitle = 'My Profile'; $active = 'profile';
require 'includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Account</span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)">My <span class="grad-text">profile</span></h1>
  </div>
</section>
<div class="container" style="padding-bottom:2rem">
  <?php if ($message): ?><div class="alert alert-<?= $msgType ?>" role="status"><?= icon($msgType === 'ok' ? 'check' : 'alert', 18) ?><div><?= e($message) ?></div></div><?php endif; ?>
  <div class="split" style="grid-template-columns:1.1fr 1fr">
    <div>
    <div class="card">
      <h3>Account details</h3>
      <div class="kv" style="grid-template-columns:1fr 1fr;margin-top:1rem">
        <div><small>Full name</small><b><?= e($user['full_name']) ?></b></div>
        <div><small>Email</small><b style="word-break:break-all"><?= e($user['email']) ?></b></div>
        <div><small>Role</small><b><?= e($user['role']) ?></b></div>
        <div><small>Verification</small><b><?= $user['is_verified'] ? '<span class="badge badge-ok">Verified</span>' : '<span class="badge badge-warn">Not verified</span>' ?></b></div>
        <div><small>Method</small><b><?= e($methodLabels[$user['verification_type']] ?? $user['verification_type']) ?></b></div>
        <div><small>JMI email</small><b style="word-break:break-all"><?= $user['jmi_email'] ? e($user['jmi_email']) : '-' ?></b></div>
        <div><small>ID card</small><b><?php if ($user['id_card_photo']): ?><a href="<?= e($user['id_card_photo']) ?>" target="_blank" rel="noopener">View</a><?php else: ?>-<?php endif; ?></b></div>
        <div><small>Registered</small><b><?= e($user['created_at']) ?></b></div>
      </div>
      <?php if ($user['verification_type'] === 'paid'): ?>
        <div class="kv" style="grid-template-columns:1fr 1fr;margin-top:1rem">
          <div><small>Registration fee</small><b>&#8377;<?= e(number_format((float)($regPay['amount'] ?? REG_FEE_INR), 2)) ?></b></div>
          <div><small>Payment</small><b><?= ($regPay && $regPay['payment_status'] === 'success') ? '<span class="badge badge-ok">Paid' . ($regPay['paid_at'] ? ' on ' . e(date('d M Y', strtotime($regPay['paid_at']))) : '') . '</span>' : '<span class="badge badge-warn">Unpaid</span>' ?></b></div>
        </div>
        <?php if (!$user['is_verified']): ?><p style="margin:1rem 0 0"><a class="btn btn-primary btn-sm" href="pay_registration.php"><?= icon('card', 16) ?> Pay &#8377;<?= e(REG_FEE_INR) ?> now</a></p><?php endif; ?>
      <?php endif; ?>
      <?php if (!$user['is_verified']): ?><p class="muted small">Verification deadline: <?= e($user['verification_deadline']) ?></p><?php endif; ?>
    </div>
    <?php if ($user['role'] !== 'admin'): ?>
    <div class="card" style="margin-top:1.5rem">
      <div class="row" style="justify-content:space-between;align-items:center">
        <h3 style="margin:0">My donations</h3>
        <a class="btn btn-primary btn-sm" href="donate.php"><?= icon('heart', 16) ?> Donate</a>
      </div>
      <?php if (!$donations): ?>
        <p class="muted small" style="margin-top:1rem">You haven't donated yet.</p>
      <?php else: ?>
        <p class="muted small" style="margin:1rem 0 .5rem">Total given: <strong>&#8377;<?= e(number_format($donTotal, 2)) ?></strong> across <?= count($donations) ?> donation<?= count($donations) > 1 ? 's' : '' ?></p>
        <?php foreach (array_slice($donations, 0, 5) as $d): ?>
          <div class="row" style="justify-content:space-between;padding:.5rem 0;border-top:1px solid rgba(255,255,255,.08)">
            <span><?= e(donationNo($d['id'])) ?> <span class="muted small">&middot; <?= e(date('d M Y', strtotime($d['paid_at']))) ?></span></span>
            <span>&#8377;<?= e(number_format($d['amount'], 2)) ?>
              &nbsp;<a href="donation_receipt.php?id=<?= (int)$d['id'] ?>">View</a> &middot;
              <a href="donation_receipt_pdf.php?id=<?= (int)$d['id'] ?>">PDF</a></span>
          </div>
        <?php endforeach; ?>
        <?php if (count($donations) > 5): ?><p style="margin:.75rem 0 0"><a href="my_donations.php">View all donations &rarr;</a></p><?php endif; ?>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    </div>
    <div class="stack">
      <div class="card" style="margin-bottom:1.5rem">
        <h3>Update profile</h3>
        <form method="POST">
          <div class="field"><label for="full_name">Full name</label><input class="input" id="full_name" type="text" name="full_name" value="<?= e($user['full_name']) ?>" required></div>
          <button class="btn btn-primary" type="submit" name="update_profile" value="1">Update</button>
        </form>
      </div>
      <div class="card">
        <h3>Change password</h3>
        <form method="POST">
          <div class="field"><label for="cp">Current password</label><input class="input" id="cp" type="password" name="current_password" autocomplete="current-password" required></div>
          <div class="field"><label for="np">New password</label><input class="input" id="np" type="password" name="new_password" minlength="6" autocomplete="new-password" required></div>
          <div class="field"><label for="cf">Confirm new password</label><input class="input" id="cf" type="password" name="confirm_password" minlength="6" autocomplete="new-password" required></div>
          <button class="btn btn-primary" type="submit" name="change_password" value="1">Change password</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require 'includes/footer.php'; ?>