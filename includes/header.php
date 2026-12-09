<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/club_config.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/components.php';
require_once __DIR__ . '/notify.php';

$pageTitle = $pageTitle ?? 'Home';
$active    = $active ?? '';
$in        = isLoggedIn();
$isAdm     = isAdmin();
$nav = function (string $key, string $href, string $label, string $ico = '') use ($active) {
    $cur = $active === $key ? ' aria-current="page"' : '';
    return '<a href="' . $href . '"' . $cur . '>' . ($ico ? icon($ico, 18) : '') . $label . '</a>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0b0b1e">
<title><?= e($pageTitle) ?> | <?= e(CLUB_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@400;500;600;700&family=Russo+One&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/club.css">
<script>document.documentElement.classList.add('js')</script>
<?php if ($in && !$isAdm) notifyCss(); ?>
</head>
<body>
  <canvas id="cursor-grid" aria-hidden="true"></canvas>
  <div id="cursor-glow" aria-hidden="true"></div>
  <div id="custom-cursor" aria-hidden="true">
    <img src="cursor.png" alt="">
  </div>
<a class="skip-link" href="#main">Skip to content</a>
<header class="nav">
  <div class="container nav-inner">
    <a class="brand" href="index.php"><span class="brand-mark"><?= icon('gamepad', 22) ?></span><?= e(CLUB_NAME) ?></a>
    <button class="nav-toggle" type="button" aria-label="Toggle menu" aria-expanded="false" aria-controls="navLinks"><?= icon('menu', 22) ?></button>
    <nav class="nav-links" id="navLinks" aria-label="Main">
      <?= $nav('home', 'index.php', 'Home') ?>
      <?= $nav('clips', 'clips.php', 'Clips') ?>
      <?= $nav('join', 'join.php', 'Community') ?>
      <?php if ($in && $isAdm): ?>
        <?= $nav('admin', 'admin.php', 'Admin Panel', 'dashboard') ?>
      <?php elseif ($in): ?>
        <?= $nav('dashboard', 'dashboard.php', 'Dashboard') ?>
        <?= $nav('bookings', 'my_bookings.php', 'My Bookings') ?>
        <?= $nav('donate', 'donate.php', 'Donate', 'heart') ?>
        <?= $nav('profile', 'profile.php', 'Profile') ?>
        <?= notifyBell($pdo, (int)$_SESSION['user_id'], $active) ?>
      <?php endif; ?>
      <?php if ($in): ?>
        <a href="logout.php"><?= icon('logout', 18) ?>Logout</a>
      <?php else: ?>
        <?= $nav('login', 'login.php', 'Login') ?>
        <a class="btn btn-primary btn-sm" href="register.php">Join the club</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<?php if ($in && !$isAdm) notifyBellScript(); ?>
<main id="main">