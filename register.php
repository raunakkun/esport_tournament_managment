<?php
require_once 'config.php';
require_once 'includes/otp.php';   // isJmiEmail()

if (isLoggedIn()) redirect('dashboard.php');

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email']);
    $password = $_POST['password'];
    $full_name = trim(strip_tags($_POST['full_name']));
    $verification_type = in_array($_POST['verification_type'] ?? '', ['email', 'id_card', 'paid'], true) ? $_POST['verification_type'] : 'email';

    if (empty($email) || empty($password) || empty($full_name)) {
        $error = 'All fields are required';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters';
    } elseif (empty($_POST['agree_terms'])) {
        $error = 'You must agree to the Terms & Conditions and Privacy Policy to register';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'Email already registered';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $deadline = date('Y-m-d H:i:s', strtotime('+48 hours'));

            $jmi_email = null;
            $id_card_photo = null;

            if ($verification_type === 'email') {
                $jmi_email = sanitize($_POST['jmi_email'] ?? '');
                if (empty($jmi_email)) {
                    $error = 'JMI email is required';
                } elseif (!isJmiEmail(cleanEmail($jmi_email))) {
                    $error = 'That is not a JMI email (@jmi.ac.in). Use your JMI email, or choose "Other email" and pay the one-time fee.';
                }
            } elseif ($verification_type === 'paid') {
                // No JMI email / ID card: unlocked by the one-time registration fee on pay_registration.php
            } else {
                $f = $_FILES['id_card'] ?? null;
                if ($f && $f['error'] === UPLOAD_ERR_OK) {
                    // Decide the extension from the real file contents, never from the uploaded name/type
                    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
                    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
                    if (!isset($map[$mime])) {
                        $error = 'Only JPG/PNG images allowed';
                    } elseif ($f['size'] > 3 * 1024 * 1024) {
                        $error = 'Image must be under 3 MB';
                    } else {
                        if (!is_dir('uploads')) mkdir('uploads', 0755, true);
                        $filename = 'uploads/' . bin2hex(random_bytes(8)) . '.' . $map[$mime];
                        if (move_uploaded_file($f['tmp_name'], $filename)) {
                            $id_card_photo = $filename;
                        } else {
                            $error = 'Failed to upload file';
                        }
                    }
                } else {
                    $error = 'ID card photo required';
                }
            }

            if (empty($error)) {
                $stmt = $pdo->prepare("INSERT INTO users (email, password, full_name, verification_type, jmi_email, id_card_photo, verification_deadline) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$email, $hashed, $full_name, $verification_type, $jmi_email, $id_card_photo, $deadline]);

                session_regenerate_id(true);
                $_SESSION['user_id'] = $pdo->lastInsertId();
                $_SESSION['role'] = 'user';
                $_SESSION['full_name'] = $full_name;

                redirect($verification_type === 'paid' ? 'verify_otp.php' : 'dashboard.php');   // paid: verify email by OTP, then pay
            }
        }
    }
}

$pageTitle = 'Register'; $active = 'register';
$vt = $_POST['verification_type'] ?? 'email';
require 'includes/header.php';
?>
<div class="container auth">
  <div class="card auth-card">
    <span class="eyebrow">Join the club</span>
    <h1>Create account</h1>
    <p class="muted">Verify as a JMI student within 48 hours to unlock bookings, or pay a one-time ₹20 fee if you have no JMI email or ID card.</p>
    <?php if ($error): ?><div class="alert alert-bad" role="alert"><?= icon('alert', 18) ?><div><?= e($error) ?></div></div><?php endif; ?>
    <form method="POST" enctype="multipart/form-data">
      <div class="field"><label for="full_name">Full name</label><input class="input" id="full_name" type="text" name="full_name" autocomplete="name" value="<?= e($_POST['full_name'] ?? '') ?>" required></div>
      <div class="field"><label for="email">Email</label><input class="input" id="email" type="email" name="email" autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>" required></div>
      <div class="field"><label for="password">Password</label>
        <div style="position:relative">
          <input class="input" id="password" type="password" name="password" autocomplete="new-password" minlength="6" required style="padding-right:2.9rem">
          <button type="button" id="togglePw" aria-label="Show password" aria-pressed="false" style="position:absolute;right:.35rem;top:50%;transform:translateY(-50%);display:grid;place-items:center;width:36px;height:36px;padding:0;border:0;background:none;color:inherit;opacity:.7;cursor:pointer">
            <svg id="pwEye" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg id="pwEyeOff" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M17.94 17.94A10.9 10.9 0 0 1 12 19c-6.4 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A10.9 10.9 0 0 1 12 4c6.4 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><path d="m1 1 22 22"/></svg>
          </button>
        </div>
        <span class="help">At least 6 characters.</span></div>

      <div class="field">
        <span class="label">Verification method</span>
        <div class="choice">
          <label><input type="radio" name="verification_type" value="email" <?= $vt === 'email' ? 'checked' : '' ?>><span>JMI Email</span></label>
          <label><input type="radio" name="verification_type" value="id_card" <?= $vt === 'id_card' ? 'checked' : '' ?>><span>ID Card Photo</span></label>
          <label><input type="radio" name="verification_type" value="paid" <?= $vt === 'paid' ? 'checked' : '' ?>><span>Other email (₹20)</span></label>
        </div>
      </div>
      <div class="field" id="emailSection"><label for="jmi_email">JMI email</label><input class="input" id="jmi_email" type="email" name="jmi_email" placeholder="yourname@jmi.ac.in" value="<?= e($_POST['jmi_email'] ?? '') ?>"></div>
      <div class="field" id="idCardSection" hidden><label for="id_card">ID card photo</label><input class="input" id="id_card" type="file" name="id_card" accept="image/jpeg,image/png"><span class="help">JPG or PNG, up to 3 MB.</span></div>
      <div class="field" id="paidSection" hidden><div class="alert alert-warn" role="note"><?= icon('card', 18) ?><div>No JMI email or ID card? Pay a one-time registration fee of <strong>&#8377;20</strong> right after signing up after you verify your email with a code. <strong>The fee is non-refundable</strong>, even if your account is not verified in time.</div></div></div>

      <div class="field">
        <label style="display:flex;align-items:flex-start;gap:.6rem;cursor:pointer;font-weight:400">
          <input type="checkbox" name="agree_terms" value="1" required <?= !empty($_POST['agree_terms']) ? 'checked' : '' ?> style="margin-top:.25rem;flex:none">
          <span>I have read and agree to the <a href="terms.php" target="_blank" rel="noopener">Terms &amp; Conditions</a> and the <a href="privacy.php" target="_blank" rel="noopener">Privacy Policy</a>.</span>
        </label>
      </div>

      <button class="btn btn-primary btn-block" type="submit">Register</button>
    </form>
    <p class="muted small" style="margin:1.2rem 0 0">Already have an account? <a href="login.php">Login</a></p>
  </div>
</div>
<script>
(function () {
  var radios = document.querySelectorAll('input[name="verification_type"]');
  function sync() {
    var t = document.querySelector('input[name="verification_type"]:checked').value;
    document.getElementById('emailSection').hidden = t !== 'email';
    document.getElementById('idCardSection').hidden = t !== 'id_card';
    document.getElementById('paidSection').hidden = t !== 'paid';
  }
  radios.forEach(function (r) { r.addEventListener('change', sync); });

  // show / hide password
  var pw = document.getElementById('password'), tg = document.getElementById('togglePw');
  var eyeOn = document.getElementById('pwEye'), eyeOff = document.getElementById('pwEyeOff');
  tg.addEventListener('click', function () {
    var show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    eyeOn.hidden = show; eyeOff.hidden = !show;
    tg.setAttribute('aria-pressed', show ? 'true' : 'false');
    tg.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
  sync();
})();
</script>
<?php require 'includes/footer.php'; ?>