<?php
require_once 'config.php';
require_once 'includes/registration_fee.php';
header('Content-Type: application/json');

function regFeeJson(bool $ok, string $msg = ''): void {
    echo json_encode(['success' => $ok, 'message' => $msg]);
    exit;
}

if (!isLoggedIn() || isAdmin()) regFeeJson(false, 'Not authorized');

$data      = json_decode(file_get_contents('php://input'), true) ?: [];
$orderId   = (string) ($data['razorpay_order_id']   ?? '');
$paymentId = (string) ($data['razorpay_payment_id'] ?? '');
$signature = (string) ($data['razorpay_signature']  ?? '');

try {
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, regFeeSecret());
    if ($signature === '' || !hash_equals($expected, $signature)) regFeeJson(false, 'Signature mismatch');

    // The order must belong to the logged-in user
    $st = $pdo->prepare("SELECT user_id FROM registration_payments WHERE razorpay_order_id = ?");
    $st->execute([$orderId]);
    $row = $st->fetch();
    if (!$row || (int) $row['user_id'] !== (int) $_SESSION['user_id']) regFeeJson(false, 'Order not found');

    if (!regFeeMarkPaid($pdo, $orderId, $paymentId)) regFeeJson(false, 'Could not record the payment');

    $_SESSION['is_verified'] = 1;
    regFeeJson(true);
} catch (Throwable $e) {
    error_log('[verify_registration_payment] ' . $e->getMessage());
    regFeeJson(false, 'Server error');
}