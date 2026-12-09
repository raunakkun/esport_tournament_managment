<?php
require_once 'config.php';
header('Content-Type: application/json');

if (!isLoggedIn() || !isset($_SESSION['pending_booking'])) {
    echo json_encode(['success' => false, 'message' => 'Not authorized']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$pb   = $_SESSION['pending_booking'];

/* ---------- Signature verification ---------- */
$orderId   = (string)($data['razorpay_order_id']   ?? '');
$paymentId = (string)($data['razorpay_payment_id'] ?? '');
$signature = (string)($data['razorpay_signature']  ?? '');

$expected = hash_hmac('sha256', $orderId . '|' . $paymentId, rzpKeySecretSafe());

if (!hash_equals($expected, $signature)) {
    $pdo->prepare("UPDATE bookings SET payment_status = 'failed' WHERE id = ? AND user_id = ?")
        ->execute([$pb['booking_id'], $_SESSION['user_id']]);
    echo json_encode(['success' => false, 'message' => 'Signature mismatch']);
    exit;
}

/* ---------- Duplicate-booking safety (BEFORE committing success) ---------- */
$dup = $pdo->prepare(
    "SELECT id FROM bookings
     WHERE user_id = ? AND event_id = ? AND payment_status = 'success' AND id != ?"
);
$dup->execute([$_SESSION['user_id'], $pb['event_id'], $pb['booking_id']]);
if ($dup->fetch()) {
    $pdo->prepare("UPDATE bookings SET payment_status = 'failed' WHERE id = ?")
        ->execute([$pb['booking_id']]);
    unset($_SESSION['pending_booking']);
    echo json_encode([
        'success' => false,
        'message' => 'Duplicate booking detected. Contact support if refund is needed.',
    ]);
    exit;
}

/* ---------- Commit success + decrement seats atomically ---------- */
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare(
        "UPDATE bookings SET razorpay_payment_id = ?, payment_status = 'success'
         WHERE id = ? AND user_id = ? AND payment_status != 'success'"
    );
    $stmt->execute([$paymentId, $pb['booking_id'], $_SESSION['user_id']]);

    $stmt = $pdo->prepare(
        "UPDATE events SET available_seats = available_seats - ?
         WHERE id = ? AND available_seats >= ?"
    );
    $stmt->execute([$pb['seats'], $pb['event_id'], $pb['seats']]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('No seats available');
    }

    $pdo->commit();
    unset($_SESSION['pending_booking']);
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('[verify_payment] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'DB error']);
}
exit;

/* ---------- Helper: resolve the Razorpay secret, with a sane fallback ---------- */
function rzpKeySecretSafe(): string {
    if (function_exists('rzpKeySecret')) return rzpKeySecret();
    if (defined('RAZORPAY_KEY_SECRET') && RAZORPAY_KEY_SECRET !== '') return (string)RAZORPAY_KEY_SECRET;
    throw new RuntimeException('Razorpay key secret not configured');
}