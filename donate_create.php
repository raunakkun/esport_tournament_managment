<?php
require_once __DIR__ . '/includes/json_guard.php';
require_once 'config.php';
require_once __DIR__ . '/includes/donation_helpers.php';

if (!isLoggedIn() || isAdmin()) jsonFail('Please log in first', 401);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($in['csrf'] ?? ''))) jsonFail('Session expired, refresh the page', 403);

$amount = (int)($in['amount'] ?? 0);
if ($amount < 10 || $amount > 100000) jsonFail('Amount must be between 10 and 100000');
$msg  = trim(mb_substr((string)($in['message'] ?? ''), 0, 500));
$anon = !empty($in['anon']) ? 1 : 0;

$keyId = rzpKeyId();
rzpKeySecret();

$s = $pdo->prepare("SELECT full_name, email FROM users WHERE id = ?");
$s->execute([$_SESSION['user_id']]);
$u = $s->fetch();
if (!$u) jsonFail('User not found', 404);

$pdo->prepare("INSERT INTO donations (user_id, donor_name, amount, message, is_anonymous) VALUES (?,?,?,?,?)")
    ->execute([$_SESSION['user_id'], $u['full_name'], $amount, $msg ?: null, $anon]);
$did = (int)$pdo->lastInsertId();

try {
    $order = razorpayCreateOrder($amount * 100, donationNo($did), ['donation_id' => $did, 'user_id' => $_SESSION['user_id']]);
} catch (Throwable $e) {
    $pdo->prepare("UPDATE donations SET payment_status='failed' WHERE id=?")->execute([$did]);
    throw $e; // json_guard exception handler will return proper JSON
}

if (!$order) {
    $pdo->prepare("UPDATE donations SET payment_status='failed' WHERE id=?")->execute([$did]);
    jsonFail('Payment gateway error, try again', 502);
}
$pdo->prepare("UPDATE donations SET razorpay_order_id=? WHERE id=?")->execute([$order['id'], $did]);

jsonOut([
    'donation_id' => $did, 'donation_no' => donationNo($did),
    'order_id' => $order['id'], 'amount' => $amount * 100,
    'key' => $keyId, 'club' => defined('CLUB_NAME') ? CLUB_NAME : 'Club',
    'name' => $u['full_name'], 'email' => $u['email'],
]);