<?php
require_once 'config.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');

$event_id = intval($_GET['event_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM events WHERE id = ?");
$stmt->execute([$event_id]);
$event = $stmt->fetch();

if (!$event) redirect('dashboard.php');

// Eligibility: verified + no duplicate booking
$check = canBookEvent($pdo, $_SESSION['user_id'], $event_id);
$blocked = $check['ok'] ? '' : $check['reason'];

$error = '';

if (!$blocked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Exactly 1 seat, whatever the client sends
    $stmt = $pdo->prepare("SELECT available_seats FROM events WHERE id = ?");
    $stmt->execute([$event_id]);
    $fresh = $stmt->fetch();
    if (!$fresh || $fresh['available_seats'] < 1) {
        $error = 'Sorry, this event is sold out.';
    } elseif (hasBookedEvent($pdo, $_SESSION['user_id'], $event_id)) {
        $error = 'You have already booked this event.';
    } else {
        $total = $event['price'];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => "https://api.razorpay.com/v1/orders",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_USERPWD => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
            CURLOPT_POSTFIELDS => json_encode([
                'amount' => (int)round($total * 100),   // Razorpay needs whole paise
                'currency' => 'INR',
                'receipt' => 'booking_' . time() . '_' . $_SESSION['user_id']
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json']
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        $order = json_decode($response, true);

        if (isset($order['id'])) {
            $stmt = $pdo->prepare("INSERT INTO bookings (user_id, event_id, seats_booked, total_amount, razorpay_order_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $event_id, 1, $total, $order['id']]);
            $booking_id = $pdo->lastInsertId();

            $_SESSION['pending_booking'] = [
                'booking_id' => $booking_id,
                'order_id' => $order['id'],
                'amount' => $total,
                'seats' => 1,
                'event_id' => $event_id
            ];
            redirect('payment.php');
        } else {
            $error = 'Failed to create payment order. Please try again.';
        }
    }
}

$pageTitle = 'Book ' . $event['title']; $active = '';
require 'includes/header.php';
?>
<div class="container auth">
  <div class="card auth-card" style="width:min(560px,100%)">
    <span class="eyebrow">Step 1 of 2</span>
    <h1>Book your seat</h1>

    <?php if ($blocked): ?>
      <div class="alert alert-bad" role="alert"><?= icon('alert', 18) ?><div><?= e($blocked) ?></div></div>
      <a class="btn btn-ghost btn-block" href="dashboard.php">Back to Dashboard</a>
    <?php else: ?>
      <?php if ($error): ?><div class="alert alert-bad" role="alert"><?= icon('alert', 18) ?><div><?= e($error) ?></div></div><?php endif; ?>
      <h3><?= e($event['title']) ?></h3>
      <ul class="meta-list">
        <li><?= icon('calendar', 16) ?> <?= e(date('D, d M Y · g:i A', strtotime($event['event_date']))) ?></li>
        <li><?= icon('pin', 16) ?> <?= e($event['venue']) ?></li>
        <li><?= icon('ticket', 16) ?> <?= (int)$event['available_seats'] ?> seats available</li>
      </ul>
      <div class="sum-row"><span class="muted">Seats</span><span>1 (max per account)</span></div>
      <div class="sum-row"><span class="muted">Price per seat</span><span><?= (float)$event['price'] > 0 ? '&#8377;' : '' ?><?= e(money($event['price'])) ?></span></div>
      <div class="sum-row total"><span>Total</span><span><?= (float)$event['price'] > 0 ? '&#8377;' : '' ?><?= e(money($event['price'])) ?></span></div>
      <form method="POST" style="margin-top:1.2rem">
        <button class="btn btn-primary btn-block btn-lg" type="submit">Proceed to payment <?= icon('arrow', 18) ?></button>
      </form>
      <p style="margin:1rem 0 0;text-align:center"><a href="dashboard.php">Cancel</a></p>
    <?php endif; ?>
  </div>
</div>
<?php require 'includes/footer.php'; ?>
