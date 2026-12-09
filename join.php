<?php
require_once 'config.php';
require_once 'includes/club_config.php';
$pageTitle = 'Join the community'; $active = 'join';
require 'includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Community</span>
    <h1 style="font-size:clamp(2rem,5vw,3.2rem)">Join the <span class="grad-text">squad</span></h1>
    <p class="lead">Discord is where the club lives: scrims, strategy talk, tournament pings and late-night lobbies.</p>
  </div>
</section>

<section class="section" style="padding-top:1.5rem">
  <div class="container">
    <div class="discord-panel reveal">
      <div>
        <span class="pill"><?= icon('discord', 16) ?> Official server</span>
        <h2 style="margin-top:1rem">Hop in. It takes 30 seconds.</h2>
        <ol class="steps">
          <li><div><b>Open the invite</b><span class="muted">Tap the button below. Discord opens in your browser or app.</span></div></li>
          <li><div><b>Read the rules &amp; pick your games</b><span class="muted">React in #roles to unlock your game channels.</span></div></li>
          <li><div><b>Say hi in #lobby</b><span class="muted">Find a squad, jump in voice, and watch for event announcements.</span></div></li>
        </ol>
        <div class="hero-actions">
          <a class="btn btn-discord btn-lg" href="<?= e(DISCORD_INVITE) ?>" target="_blank" rel="noopener noreferrer"><?= icon('discord', 22) ?> Join Discord server</a>
        </div>
      </div>
      <div class="perks">
        <div class="perk"><span class="ico"><?= icon('trophy', 22) ?></span><div><b>Tournament pings</b><br><span class="muted small">Brackets and seat drops before anyone else.</span></div></div>
        <div class="perk"><span class="ico"><?= icon('users', 22) ?></span><div><b>Find your squad</b><br><span class="muted small">Looking-for-group channels for every game.</span></div></div>
        <div class="perk"><span class="ico"><?= icon('film', 22) ?></span><div><b>Clip of the week</b><br><span class="muted small">Post your plays and get featured on the site.</span></div></div>
        <div class="perk"><span class="ico"><?= icon('shield', 22) ?></span><div><b>Friendly &amp; moderated</b><br><span class="muted small">Respect first. Toxicity gets a timeout.</span></div></div>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-head"><div><span class="eyebrow">Follow along</span><h2>Our social channels</h2></div></div>
    <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(310px,1fr))">
      <?php $i = 0; foreach (array_keys(SOCIALS) as $k) echo socialCard($k, $i++); ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="cta-band reveal">
      <h2>Want to see the plays first?</h2>
      <p>Our clips page collects the best moments from tournaments and community nights.</p>
      <a class="btn btn-primary btn-lg" href="clips.php"><?= icon('play', 20) ?> Watch clips</a>
    </div>
  </div>
</section>
<?php require 'includes/footer.php'; ?>
