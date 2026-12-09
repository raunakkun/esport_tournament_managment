<?php
/**
 * One-time registration fee for students who have no JMI email / JMI ID card.
 * Needs in config.php: RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET (or an rzpKeySecret() function).
 * Needs the table from migration_registration_fee.sql.
 */

if (!defined('REG_FEE_INR'))         define('REG_FEE_INR', 20);   // change the fee here
if (!defined('REG_FEE_SHOW_ERRORS')) define('REG_FEE_SHOW_ERRORS', defined('MAIL_DEBUG') && MAIL_DEBUG);

function regFeeSecret(): string {
    if (function_exists('rzpKeySecret')) return (string) rzpKeySecret();
    if (defined('RAZORPAY_KEY_SECRET') && RAZORPAY_KEY_SECRET !== '') return (string) RAZORPAY_KEY_SECRET;
    throw new RuntimeException('Razorpay key secret not configured');
}

function regFeeAmountStr(): string {
    return number_format((float) REG_FEE_INR, 2, '.', '');
}

/** Create a Razorpay order for the fee. Returns the order id. */
function regFeeCreateOrder(int $userId): string {
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_USERPWD        => RAZORPAY_KEY_ID . ':' . regFeeSecret(),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode([
            'amount'   => (int) round(REG_FEE_INR * 100),
            'currency' => 'INR',
            'receipt'  => 'reg_' . $userId . '_' . time(),
            'notes'    => ['purpose' => 'registration_fee', 'user_id' => (string) $userId],
        ]),
    ]);
    $res  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($res === false) throw new RuntimeException('Razorpay connection failed: ' . $err);
    $j = json_decode($res, true) ?: [];
    if ($code >= 400 || empty($j['id'])) {
        throw new RuntimeException('Razorpay error: ' . ($j['error']['description'] ?? ('HTTP ' . $code)));
    }
    return (string) $j['id'];
}

/** Reuse this user's open order (less than a day old) or create a new one. */
function regFeeGetOrCreate(PDO $pdo, int $userId): string {
    $st = $pdo->prepare(
        "SELECT razorpay_order_id FROM registration_payments
         WHERE user_id = ? AND payment_status = 'pending' AND amount = ?
           AND created_at > (NOW() - INTERVAL 1 DAY)
         ORDER BY id DESC LIMIT 1"
    );
    $st->execute([$userId, regFeeAmountStr()]);
    $existing = $st->fetchColumn();
    if ($existing) return (string) $existing;

    $orderId = regFeeCreateOrder($userId);
    $pdo->prepare("INSERT INTO registration_payments (user_id, amount, razorpay_order_id) VALUES (?, ?, ?)")
        ->execute([$userId, regFeeAmountStr(), $orderId]);
    return $orderId;
}

/**
 * Mark an order paid and verify the user. Safe to call many times
 * (browser verify + webhook). Returns false if the order is not a registration order.
 */
function regFeeMarkPaid(PDO $pdo, string $orderId, string $paymentId): bool {
    if ($orderId === '' || $paymentId === '') return false;
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, user_id, payment_status FROM registration_payments WHERE razorpay_order_id = ? FOR UPDATE");
        $st->execute([$orderId]);
        $row = $st->fetch();
        if (!$row) { $pdo->rollBack(); return false; }

        if ($row['payment_status'] !== 'success') {
            $pdo->prepare("UPDATE registration_payments SET payment_status = 'success', razorpay_payment_id = ?, paid_at = NOW() WHERE id = ?")
                ->execute([$paymentId, $row['id']]);
        }
        $pdo->prepare("UPDATE users SET is_verified = 1, otp = NULL WHERE id = ? AND verification_type = 'paid'")
            ->execute([$row['user_id']]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Successful registration payments for the admin panel. null = table missing (migration not run). */
function regFeeAdminList(PDO $pdo): ?array {
    try {
        return $pdo->query(
            "SELECT r.*, u.full_name, u.email
             FROM registration_payments r JOIN users u ON u.id = r.user_id
             WHERE r.payment_status = 'success'
             ORDER BY r.paid_at DESC, r.id DESC"
        )->fetchAll();
    } catch (PDOException $e) {
        return null;
    }
}