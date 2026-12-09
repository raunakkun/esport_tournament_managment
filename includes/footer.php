</main>
<footer class="foot">
  <div class="container">
    <div class="foot-grid">
      <div>
        <a class="brand" href="index.php"><span class="brand-mark"><?= icon('gamepad', 22) ?></span><?= e(CLUB_NAME) ?></a>
        <p class="muted" style="margin-top:1rem;max-width:36ch"><?= e(CLUB_TAGLINE) ?></p>
        <div class="row">
          <a class="icon-btn" href="<?= e(DISCORD_INVITE) ?>" target="_blank" rel="noopener noreferrer" aria-label="Discord"><?= icon('discord', 20) ?></a>
          <?php foreach (SOCIALS as $k => $s): ?>
            <a class="icon-btn" href="<?= e($s[1]) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($s[0]) ?>"><?= icon($k, 20) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <div>
        <h4>Explore</h4>
        <ul><li><a href="index.php">Home</a></li><li><a href="clips.php">Clips</a></li><li><a href="join.php">Join Discord</a></li><li><a href="register.php">Create account</a></li></ul>
      </div>
      <div>
        <h4>Account</h4>
        <ul><li><a href="login.php">Login</a></li><li><a href="dashboard.php">Dashboard</a></li><li><a href="my_bookings.php">My bookings</a></li></ul>
      </div>
      <div>
        <h4>Legal</h4>
        <ul><li><a href="privacy.php">Privacy Policy</a></li><li><a href="terms.php">Terms &amp; Conditions</a></li></ul>
      </div>
    </div>
    <div class="foot-bottom">&copy; <?= date('Y') ?> <?= e(CLUB_NAME) ?>. All rights reserved.</div>
  </div>
</footer>
<script src="assets/js/club.js" defer></script>
<script src="assets/js/custom-cursor.js" defer></script>
<script src="assets/js/cursor-grid.js" defer></script>
</body>
</html>