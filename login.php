<?php
require_once 'config.php';

if (isLoggedIn()) {
    redirect(isAdmin() ? 'admin.php' : 'dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email']);
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['is_verified'] = $user['is_verified'];

        redirect($user['role'] === 'admin' ? 'admin.php' : 'dashboard.php');
    } else {
        $error = 'Invalid credentials';
    }
}

$pageTitle = 'Login'; $active = 'login';
require 'includes/header.php';
?>
<div class="container auth">
  <div class="card auth-card">
    <span class="eyebrow">Welcome back</span>
    <h1>Login</h1>
    <p class="muted">Sign in to book seats and manage your events.</p>
    <?php if ($error): ?><div class="alert alert-bad" role="alert"><?= icon('alert', 18) ?><div><?= e($error) ?></div></div><?php endif; ?>
    <form method="POST">
      <div class="field"><label for="email">Email</label><input class="input" id="email" type="email" name="email" autocomplete="email" required></div>
      <div class="field"><label for="password">Password</label><input class="input" id="password" type="password" name="password" autocomplete="current-password" required></div>
      <button class="btn btn-primary btn-block" type="submit">Login</button>
    </form>
    <p class="muted small" style="margin:1.2rem 0 0">No account? <a href="register.php">Register</a></p>
  </div>
</div>
<?php require 'includes/footer.php'; ?>
