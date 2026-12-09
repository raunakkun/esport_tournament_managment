<?php
/**
 * Automatic OTP helper (PHPMailer + Gmail SMTP).
 *
 * Needs:  composer require phpmailer/phpmailer   (run in the project root, so /vendor exists)
 * Needs in config.php: SMTP_HOST, SMTP_USER, SMTP_PASS, SMTP_PORT, MAIL_FROM, MAIL_FROM_NAME
 * Optional in config.php: define('MAIL_DEBUG', true);  -> shows the real SMTP error on screen (turn OFF in production)
 */

$__autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($__autoload)) require_once $__autoload;
unset($__autoload);

use PHPMailer\PHPMailer\PHPMailer;

const OTP_TTL_MINUTES  = 10;   // code expires after this
const OTP_RESEND_SECS  = 60;   // wait between sends
const OTP_MAX_ATTEMPTS = 5;    // wrong guesses before a new code is required

/** Only real JMI addresses (jmi.ac.in or any subdomain such as st.jmi.ac.in) */
function isJmiEmail(string $email): bool {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    $domain = strtolower(substr(strrchr($email, '@'), 1));
    return $domain === 'jmi.ac.in' || str_ends_with($domain, '.jmi.ac.in');
}

/** Clean a stored address: trims spaces, strips "mailto:" and markdown/HTML leftovers, lowercases */
function cleanEmail(?string $raw): string {
    $raw = trim((string) $raw);
    if ($raw === '') return '';
    if (preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $raw, $m)) return strtolower($m[0]);
    return strtolower($raw);
}

/** The JMI address to send the OTP to: jmi_email first, then the login email if that is a JMI address. */
function jmiAddressFor(array $user): string {
    foreach (['jmi_email', 'email'] as $col) {
        $e = cleanEmail($user[$col] ?? '');
        if ($e !== '' && isJmiEmail($e)) return $e;
    }
    return '';
}

/** Where the code goes: paid-signup users get it on their login email, everyone else on their JMI address. */
function otpAddressFor(array $user): string {
    if (($user['verification_type'] ?? '') === 'paid') {
        $e = cleanEmail($user['email'] ?? '');
        return ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) ? $e : '';
    }
    return jmiAddressFor($user);
}

/** Seconds the user must still wait before requesting another code (0 = can send now) */
function otpCooldownLeft(array $user): int {
    if (empty($user['otp_last_sent_at'])) return 0;
    $left = OTP_RESEND_SECS - (time() - strtotime($user['otp_last_sent_at']));
    return (int) max(0, min(OTP_RESEND_SECS, $left));   // never longer than the resend window
}

/**
 * Generate a fresh OTP, email it, and only then store it.
 * Returns true on success, or an error string.
 */
function sendOtp(PDO $pdo, array $user) {
    $to = otpAddressFor($user);
    if ($to === '') {
        error_log('OTP: no valid JMI address for user ' . $user['id'] . ' (jmi_email=' . var_export($user['jmi_email'] ?? null, true) . ')');
        return (defined('MAIL_DEBUG') && MAIL_DEBUG)
            ? 'No valid JMI email. Stored jmi_email = ' . var_export($user['jmi_email'] ?? null, true)
            : 'No valid JMI email on this account.';
    }
    if (otpCooldownLeft($user) > 0) {
        return 'Please wait ' . otpCooldownLeft($user) . ' seconds before requesting another code.';
    }
    if (!class_exists(PHPMailer::class)) {
        error_log('OTP mail failed: PHPMailer not installed (run "composer require phpmailer/phpmailer" in the project root).');
        return (defined('MAIL_DEBUG') && MAIL_DEBUG)
            ? 'PHPMailer is not installed. Run: composer require phpmailer/phpmailer'
            : 'Email service is not available right now. Please try again later.';
    }

    $otp     = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash    = password_hash($otp, PASSWORD_DEFAULT);
    $expires = date('Y-m-d H:i:s', time() + OTP_TTL_MINUTES * 60);
    $now     = date('Y-m-d H:i:s');   // PHP time everywhere, so MySQL/PHP timezone differences cannot break the cooldown

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = str_replace(' ', '', SMTP_PASS);   // Google shows app passwords with spaces
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 15;

        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($to, $user['full_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Your verification code: ' . $otp;

        $name = htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8');
        $what = (($user['verification_type'] ?? '') === 'paid') ? 'email' : 'JMI email';
        $mail->Body = "
            <div style='font-family:Arial,sans-serif;max-width:480px;margin:auto'>
              <h2>Verify your account</h2>
              <p>Hi {$name}, use this code to verify your {$what}:</p>
              <p style='font-size:32px;letter-spacing:8px;font-weight:bold;background:#f3f3f3;padding:14px;text-align:center;border-radius:8px'>{$otp}</p>
              <p>It expires in " . OTP_TTL_MINUTES . " minutes. If you didn't create an account, ignore this email.</p>
            </div>";
        $mail->AltBody = "Your verification code is {$otp}. It expires in " . OTP_TTL_MINUTES . " minutes.";

        $mail->send();
    } catch (\Throwable $e) {
        $detail = isset($mail) && $mail->ErrorInfo ? $mail->ErrorInfo : $e->getMessage();
        error_log('OTP mail failed: ' . $detail);
        return (defined('MAIL_DEBUG') && MAIL_DEBUG)
            ? 'Mail error: ' . $detail
            : 'Could not send the email right now. Please try again shortly.';
    }

    // Email really went out -> now save the hash and start the cooldown
    if (($user['verification_type'] ?? '') === 'paid') {
        // paid signups have no JMI email: never touch jmi_email
        $pdo->prepare("UPDATE users SET otp = ?, otp_expires_at = ?, otp_attempts = 0, otp_last_sent_at = ? WHERE id = ?")
            ->execute([$hash, $expires, $now, $user['id']]);
    } else {
        $pdo->prepare("UPDATE users SET jmi_email = ?, otp = ?, otp_expires_at = ?, otp_attempts = 0, otp_last_sent_at = ? WHERE id = ?")
            ->execute([$to, $hash, $expires, $now, $user['id']]);
    }
    return true;
}

/**
 * Check a submitted code. Returns true if correct, or an error string.
 * Marks the user verified on success.
 */
function checkOtp(PDO $pdo, array $user, string $entered) {
    if (empty($user['otp'])) return 'No code has been sent yet. Click "Resend code".';

    if (empty($user['otp_expires_at']) || strtotime($user['otp_expires_at']) < time()) {
        return 'This code has expired. Please request a new one.';
    }
    if ((int) $user['otp_attempts'] >= OTP_MAX_ATTEMPTS) {
        return 'Too many wrong attempts. Please request a new code.';
    }
    if (!preg_match('/^\d{6}$/', $entered) || !password_verify($entered, $user['otp'])) {
        $pdo->prepare("UPDATE users SET otp_attempts = otp_attempts + 1 WHERE id = ?")->execute([$user['id']]);
        return 'Invalid code. Please try again.';
    }

    if (($user['verification_type'] ?? '') === 'paid') {
        // Email confirmed only. The account itself unlocks after the registration fee is paid.
        $pdo->prepare("UPDATE users SET email_verified = 1, otp = NULL, otp_expires_at = NULL, otp_attempts = 0 WHERE id = ?")
            ->execute([$user['id']]);
    } else {
        $pdo->prepare("UPDATE users SET is_verified = 1, otp = NULL, otp_expires_at = NULL, otp_attempts = 0 WHERE id = ?")
            ->execute([$user['id']]);
    }
    return true;
}