<?php
// Called ONLY by the Python scanner app. POST: token=<qr text>  + header X-Scanner-Key
ob_start();                       // catch any stray output (warnings, spaces, BOM) from included files
ini_set('display_errors', '0');   // never print PHP errors into the JSON
error_reporting(E_ALL);

function out(string $status, string $msg, array $extra = [], int $code = 200): void {
    while (ob_get_level() > 0) ob_end_clean();   // throw away anything printed before the JSON
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => $status, 'message' => $msg] + $extra);
    exit;
}
set_exception_handler(function (Throwable $e) {
    error_log('api_checkin: ' . $e->getMessage());
    out('error', 'Server error: ' . $e->getMessage(), [], 500);
});
register_shutdown_function(function () {         // fatal errors (e.g. undefined function)
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        out('error', 'PHP fatal: ' . $err['message'], [], 500);
    }
});

require_once 'config.php';
require_once __DIR__ . '/includes/ticket_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out('error', 'POST only', [], 405);
$key = $_SERVER['HTTP_X_SCANNER_KEY'] ?? '';
if (!hash_equals(SCANNER_API_KEY, $key)) out('error', 'Unauthorized scanner', [], 401);

$bookingId = parseTicketToken($_POST['token'] ?? '');
if (!$bookingId) out('invalid', 'Fake or damaged QR code');

$stmt = $pdo->prepare("
    SELECT b.id, b.user_id, b.event_id, b.seats_booked, b.payment_status, b.booking_status,
           u.full_name, e.title, e.winner_announced_at
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    JOIN events e ON e.id = b.event_id
    WHERE b.id = ?");
$stmt->execute([$bookingId]);
$b = $stmt->fetch();
if (!$b) out('invalid', 'Booking not found');

$info = ['name' => $b['full_name'], 'event' => $b['title'], 'seats' => (int)$b['seats_booked'], 'booking_id' => (int)$b['id']];

if ($b['payment_status'] !== 'success')  out('unpaid', 'Payment not completed', $info);
if ($b['booking_status'] !== 'confirmed') out('cancelled', 'Booking was cancelled', $info);
if ($b['winner_announced_at'])           out('closed', 'Event is over (results announced)', $info);

$pdo->beginTransaction();
try {
    $q = $pdo->prepare("SELECT id, status, checked_in_at FROM event_participants WHERE event_id = ? AND user_id = ? FOR UPDATE");
    $q->execute([$b['event_id'], $b['user_id']]);
    $p = $q->fetch();

    if (!$p) {
        $pdo->prepare("INSERT INTO event_participants (event_id, user_id, booking_id, status, checked_in_at) VALUES (?,?,?,'checked_in',NOW())")
            ->execute([$b['event_id'], $b['user_id'], $b['id']]);
        $pdo->commit();
        out('ok', 'Checked in', $info);
    }
    if ($p['status'] === 'disqualified') { $pdo->rollBack(); out('disqualified', 'Player is disqualified', $info); }
    if ($p['status'] === 'checked_in')   { $pdo->rollBack(); out('already', 'Already checked in', $info + ['checked_in_at' => $p['checked_in_at']]); }

    $pdo->prepare("UPDATE event_participants SET status='checked_in', checked_in_at=NOW() WHERE id = ?")->execute([$p['id']]);
    $pdo->commit();
    out('ok', 'Checked in', $info);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    out('error', 'Server error: ' . $ex->getMessage(), [], 500);
}