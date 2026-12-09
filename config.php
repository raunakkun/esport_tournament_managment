<?php
session_start();
$host = 'localhost';
$dbname = 'event_booking_db';
$username = 'root';
$password = 'Raunakshukla@gp4';

define('CLUB_NAME', 'Finix Club');
define('CLUB_ADDRESS', 'Street, City, State - PIN');
define('CLUB_EMAIL', 'raunak@gmail.com');
define('CLUB_GSTIN', '');   // leave empty if not GST registered
define('GST_RATE', 0);      // e.g. 18 if registered; ticket price is treated as GST-inclusive

define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_USER', 'raunakshuklaofficialwork@gmail.com');
define('SMTP_PASS', 'bamxptnirurzlabw');   // Gmail: use an App Password
define('SMTP_PORT', 587);
define('MAIL_FROM', 'raunakshuklaofficialwork@gmail.com');
define('MAIL_FROM_NAME', 'JMI Gaming Club');

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Razorpay credentials
define('RAZORPAY_KEY_ID', 'rzp_test_U7eZqjGetNbeqD');
define('RAZORPAY_KEY_SECRET', '2snzsEV48pxfqi8VRJQ5RvX5');

function csrfToken() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrfField() {
    return '<input type="hidden" name="csrf" value="' . csrfToken() . '">';
}
function verifyCsrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            http_response_code(403);
            die('Invalid CSRF token');
        }
    }
}

function checkLoginRate($pdo, $email) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE");
    $stmt->execute([$email]);
    return $stmt->fetchColumn() >= 5;
}
function recordLoginAttempt($pdo, $email) {
    $pdo->prepare("INSERT INTO login_attempts (email, attempted_at) VALUES (?, NOW())")->execute([$email]);
}

// Cleanup expired accounts
function cleanupExpiredAccounts($pdo) {
    $stmt = $pdo->prepare("DELETE FROM users WHERE is_verified = 0 AND verification_deadline < NOW() AND role = 'user'");
    $stmt->execute();
}

// Check if user has already booked a specific event (successful/pending payment)
function hasBookedEvent($pdo, $userId, $eventId) {
    $stmt = $pdo->prepare("
        SELECT id FROM bookings 
        WHERE user_id = ? AND event_id = ? 
        AND (payment_status = 'success' OR (payment_status = 'pending' AND created_at > NOW() - INTERVAL 30 MINUTE))
    ");
    $stmt->execute([$userId, $eventId]);
    return $stmt->fetch() !== false;
}

// Check if user can book (must be verified + not already booked)
function canBookEvent($pdo, $userId, $eventId) {
    $stmt = $pdo->prepare("SELECT is_verified FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $u = $stmt->fetch();
    if (!$u || !$u['is_verified']) return ['ok' => false, 'reason' => 'Your account must be verified before booking.'];
    if (hasBookedEvent($pdo, $userId, $eventId)) return ['ok' => false, 'reason' => 'You have already booked this event.'];
    return ['ok' => true];
}

// Helper functions
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function redirect($url) {
    header("Location: $url");
    exit;
}

function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// Run cleanup on each request
cleanupExpiredAccounts($pdo);
?>