<?php
// TEMPORARY diagnostic page. Open it in the browser, read the result, then DELETE this file.
require_once 'config.php';
header('Content-Type: text/plain; charset=utf-8');
if (!isLoggedIn() || !isAdmin()) { http_response_code(403); exit("Log in as admin first."); }

echo "PHP version: " . PHP_VERSION . "\n";
echo "openssl loaded: " . (extension_loaded('openssl') ? 'yes' : 'NO  <-- enable extension=openssl in php.ini') . "\n";
$auto = __DIR__ . '/vendor/autoload.php';
echo "vendor/autoload.php: " . (is_file($auto) ? 'found' : 'MISSING  <-- run: composer require phpmailer/phpmailer') . "\n";

$cols = $pdo->query("SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH len FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='users'")->fetchAll(PDO::FETCH_KEY_PAIR);
foreach (['otp', 'otp_expires_at', 'otp_attempts', 'otp_last_sent_at'] as $c) {
    echo "users.$c: " . (array_key_exists($c, $cols) ? 'ok' : 'MISSING  <-- run the OTP migration SQL') . "\n";
}
if (isset($cols['otp']) && $cols['otp'] !== null && $cols['otp'] < 60) echo "users.otp is VARCHAR({$cols['otp']})  <-- must be VARCHAR(255)\n";

if (!is_file($auto)) exit("\nStop: install PHPMailer first.\n");
require $auto;

$to = $_GET['to'] ?? SMTP_USER;
echo "\nSending a test mail to $to ...\n\n";
$mail = new PHPMailer\PHPMailer\PHPMailer(true);
try {
    $mail->SMTPDebug   = 2;
    $mail->Debugoutput = function ($s) { echo trim($s) . "\n"; };
    $mail->isSMTP();
    $mail->Host = SMTP_HOST; $mail->SMTPAuth = true;
    $mail->Username = SMTP_USER; $mail->Password = str_replace(' ', '', SMTP_PASS);
    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = SMTP_PORT; $mail->Timeout = 15;
    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
    $mail->addAddress($to);
    $mail->Subject = 'SMTP test'; $mail->Body = 'It works.';
    $mail->send();
    echo "\nRESULT: SENT OK\n";
} catch (Throwable $e) {
    echo "\nRESULT: FAILED -> " . $mail->ErrorInfo . "\n";
}