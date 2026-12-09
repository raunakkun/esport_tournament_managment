<?php
require_once __DIR__ . '/includes/json_guard.php';
require_once 'config.php';
require_once __DIR__ . '/includes/donation_helpers.php';

if (!isLoggedIn() || isAdmin()) jsonFail('Please log in first', 401);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($in['csrf'] ?? ''))) jsonFail('Session expired', 403);

$did = (int)($in['donation_id'] ?? 0);
$pid = (string)($in['razorpay_payment_id'] ?? '');
$oid = (string)($in['razorpay_order_id'] ?? '');
$sig = (string)($in['razorpay_signature'] ?? '');

$s = $pdo->prepare("SELECT * FROM donations WHERE id = ? AND user_id = ?");
$s->execute([$did, $_SESSION['user_id']]);
$d = $s->fetch();
if (!$d || $d['razorpay_order_id'] !== $oid) jsonFail('Donation not found', 404);

if ($d['payment_status'] === 'success') jsonOut(['redirect' => 'donation_receipt.php?id=' . $did]);

$expected = hash_hmac('sha256', $oid . '|' . $pid, rzpKeySecret());
if (!hash_equals($expected, $sig)) {
    $pdo->prepare("UPDATE donations SET payment_status='failed' WHERE id=? AND payment_status='pending'")->execute([$did]);
    jsonFail('Payment signature mismatch', 400);
}

$pdo->prepare("UPDATE donations SET payment_status='success', razorpay_payment_id=?, paid_at=NOW() WHERE id=? AND payment_status='pending'")
    ->execute([$pid, $did]);

jsonOut(['redirect' => 'donation_receipt.php?id=' . $did]);