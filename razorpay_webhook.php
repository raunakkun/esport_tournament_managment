<?php
require_once 'config.php';
require_once __DIR__ . '/includes/donation_helpers.php';
require_once __DIR__ . '/includes/registration_fee.php';

// Configure RAZORPAY_WEBHOOK_SECRET in config.php.
// DO NOT hardcode the secret in this file.
$webhook_secret = defined('RAZORPAY_WEBHOOK_SECRET') ? (string)RAZORPAY_WEBHOOK_SECRET : '';
if ($webhook_secret === '') {
    error_log('[donation webhook] RAZORPAY_WEBHOOK_SECRET not configured');
    http_response_code(500);
    exit('Webhook secret not configured');
}

$payload   = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';

$expected = hash_hmac('sha256', $payload, $webhook_secret);
if (!hash_equals($expected, $signature)) {
    http_response_code(400);
    exit('Invalid signature');
}

$data  = json_decode($payload, true) ?: [];
$event = $data['event'] ?? '';

try {
    if ($event === 'payment.captured' || $event === 'order.paid') {
        $payment    = $data['payload']['payment']['entity'] ?? [];
        $order_id   = (string)($payment['order_id'] ?? '');
        $payment_id = (string)($payment['id'] ?? '');

        if ($order_id !== '' && $payment_id !== '') {
            // Idempotent: only transition pending -> success.
            // If donate_verify.php already marked it success, this is a no-op.
            $pdo->prepare(
                "UPDATE donations
                 SET payment_status='success',
                     razorpay_payment_id=?,
                     paid_at=COALESCE(paid_at, NOW())
                 WHERE razorpay_order_id=? AND payment_status='pending'"
            )->execute([$payment_id, $order_id]);

            // Registration-fee orders: unlock the account even if the browser never came back.
            // Own try/catch so a missing table can never break donation handling.
            try {
                regFeeMarkPaid($pdo, $order_id, $payment_id);
            } catch (Throwable $regErr) {
                error_log('[registration webhook] ' . $regErr->getMessage());
            }
        }
    } elseif ($event === 'payment.failed') {
        $payment  = $data['payload']['payment']['entity'] ?? [];
        $order_id = (string)($payment['order_id'] ?? '');

        if ($order_id !== '') {
            $pdo->prepare(
                "UPDATE donations SET payment_status='failed'
                 WHERE razorpay_order_id=? AND payment_status='pending'"
            )->execute([$order_id]);
        }
    }

    http_response_code(200);
    echo 'OK';
} catch (Throwable $e) {
    error_log('[donation webhook] ' . $e->getMessage());
    http_response_code(500);
    echo 'Error';
}