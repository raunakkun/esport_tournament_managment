<?php
require_once 'config.php';
require_once 'includes/polls.php';
if (!isLoggedIn()) redirect('login.php');
$pollId = (int)($_GET['id'] ?? $_POST['poll_id'] ?? 0);
if (isAdmin()) redirect($pollId ? 'admin.php?view=polls&poll=' . $pollId : 'admin.php?view=polls');

csrfToken();
verifyCsrf();

$uid = (int)$_SESSION['user_id'];
$st = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$st->execute([$uid]);
$user = $st->fetch();
if (!$user) redirect('logout.php');
$verified = !empty($user['is_verified']);

$ready = pollsReady($pdo);
$flash = $_SESSION['poll_flash'] ?? null;
unset($_SESSION['poll_flash']);

// ---- Cast a vote ----
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cast_vote'])) {
    if (!$verified) {
        $_SESSION['poll_flash'] = ['warn', 'Verify your account before you vote.'];
    } else {
        $picked = $_POST['option'] ?? [];
        [$ok, $msg] = pollCast($pdo, $pollId, $uid, is_array($picked) ? $picked : [$picked]);
        $_SESSION['poll_flash'] = [$ok ? 'ok' : 'warn', $msg];
    }
    redirect('polls.php?id=' . $pollId);
}

$poll = null; $options = []; $mine = []; $voters = 0; $list = [];
if ($ready) {
    if ($pollId > 0) {
        $poll = pollFetch($pdo, $pollId);
        if ($poll) {
            $options = pollOptions($pdo, $pollId);
            $mine    = pollUserVotes($pdo, $pollId, $uid);
            $voters  = pollVoterCount($pdo, $pollId);
        }
    } else {
        $list = pollFetchAll($pdo);
        $votedIds = [];
        $vs = $pdo->prepare("SELECT DISTINCT poll_id FROM poll_votes WHERE user_id = ?");
        $vs->execute([$uid]);
        $votedIds = array_flip(array_map('intval', $vs->fetchAll(PDO::FETCH_COLUMN)));
    }
}

$pageTitle = $poll ? 'Poll' : 'Polls'; $active = 'polls';
require 'includes/header.php';
pollsCss();
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Community</span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)"><?= $poll ? e($poll['question']) : 'Polls' ?></h1>
  </div>
</section>

<section class="section" style="padding-top:1.5rem">
  <div class="container">
    <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-ok' : 'alert-warn' ?>" role="status" style="margin-bottom:1.25rem"><div><?= e($flash[1]) ?></div></div><?php endif; ?>

    <?php if (!$ready): ?>
      <div class="empty">Polls are not available yet. Please check back soon.</div>

    <?php elseif ($pollId > 0 && !$poll): ?>
      <div class="empty">This poll does not exist or was removed.</div>
      <p style="margin-top:1rem"><a class="btn btn-ghost btn-sm" href="polls.php">&larr; All polls</a></p>

    <?php elseif ($poll):
      $state = pollState($poll);
      $open = $state === 'open';
      $hasVoted = (bool)$mine;
      $canVote = $open && $verified && (!$hasVoted || $poll['allow_change']);
      $showRes = pollResultsVisible($poll, $hasVoted);
      $winners = pollWinnerIds($options);
      $max = $poll['poll_type'] === 'multiple' ? (int)$poll['max_choices'] : 1;
    ?>
      <p style="margin-bottom:1rem"><a class="btn btn-ghost btn-sm" href="polls.php">&larr; All polls</a></p>

      <div class="pl-box">
        <div class="pl-meta" style="margin-bottom:.6rem">
          <span class="pl-badge <?= $state ?>"><?= e(pollStateLabel($state)) ?></span>
          <?php if ($hasVoted): ?><span class="pl-badge voted">You voted</span><?php endif; ?>
          <span><?= $voters ?> <?= $voters === 1 ? 'member has' : 'members have' ?> voted</span>
          <?php if ($open && $poll['closes_at']): ?><span>&middot; closes <?= e(date('d M Y, g:i A', strtotime($poll['closes_at']))) ?></span><?php endif; ?>
        </div>
        <?php if ($poll['description']): ?><p style="margin:0 0 .75rem"><?= nl2br(e($poll['description'])) ?></p><?php endif; ?>
        <p class="pl-note" style="margin:0">
          <?= $max === 1 ? 'Pick one option.' : 'Pick up to ' . $max . ' options.' ?>
          <?= $poll['is_anonymous'] ? 'Voting is anonymous.' : 'Admins can see who voted for what.' ?>
          <?= $poll['allow_change'] ? 'You can change your vote until the poll closes.' : 'Votes cannot be changed once cast.' ?>
        </p>
      </div>

      <?php if ($state === 'announced'): ?>
        <div class="alert alert-ok" style="margin-bottom:1.25rem">
          <div>
            <strong><?= $winners ? (count($winners) > 1 ? 'It is a tie: ' : 'Winner: ') : 'Result: ' ?></strong>
            <?php
              if ($winners) {
                  $names = [];
                  foreach ($options as $o) if (in_array((int)$o['id'], $winners, true)) $names[] = e($o['label']);
                  echo implode(' &amp; ', $names);
              } else echo 'no votes were cast.';
            ?>
            <?php if ($poll['result_note']): ?><p class="small" style="margin-top:.4rem"><?= nl2br(e($poll['result_note'])) ?></p><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if (!$verified && $open): ?>
        <div class="alert alert-warn" style="margin-bottom:1.25rem"><div>Only verified members can vote. <a href="dashboard.php"><strong>Check your verification status</strong></a></div></div>
      <?php endif; ?>

      <?php if ($canVote): ?>
        <form method="POST" class="pl-box" id="voteForm">
          <?= csrfField() ?>
          <input type="hidden" name="poll_id" value="<?= (int)$poll['id'] ?>">
          <h2 style="font-size:1.05rem;margin:0 0 .9rem"><?= $hasVoted ? 'Change your vote' : 'Cast your vote' ?></h2>
          <?php foreach ($options as $o): $isMulti = $max > 1; ?>
            <label class="pl-opt">
              <input type="<?= $isMulti ? 'checkbox' : 'radio' ?>" name="option[]" value="<?= (int)$o['id'] ?>" <?= in_array((int)$o['id'], $mine, true) ? 'checked' : '' ?>>
              <span><?= e($o['label']) ?></span>
            </label>
          <?php endforeach; ?>
          <button class="btn btn-primary" type="submit" name="cast_vote" value="1" style="margin-top:.5rem"><?= $hasVoted ? 'Update vote' : 'Submit vote' ?></button>
        </form>
        <?php if ($max > 1): ?>
        <script>
        (function () {
          var f = document.getElementById('voteForm'), max = <?= $max ?>;
          f.addEventListener('change', function (e) {
            if (e.target.type !== 'checkbox') return;
            if (f.querySelectorAll('input[type=checkbox]:checked').length > max) {
              e.target.checked = false;
              alert('You can pick up to ' + max + ' options.');
            }
          });
        })();
        </script>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($showRes): ?>
        <div class="pl-box">
          <h2 style="font-size:1.05rem;margin:0 0 .9rem"><?= $state === 'announced' ? 'Final result' : 'Results so far' ?></h2>
          <?= pollResultsHtml($options, $voters, $mine, $winners, $state === 'announced') ?>
          <?php if ($poll['poll_type'] === 'multiple'): ?><p class="pl-note">Percentages are out of the <?= $voters ?> members who voted, so they can add up to more than 100%.</p><?php endif; ?>
        </div>
      <?php elseif ($open || $state !== 'announced'): ?>
        <div class="pl-box"><p class="muted" style="margin:0">
          <?= $poll['results_mode'] === 'after_announce' ? 'Results stay hidden until the admin announces them.' : 'Vote to see how everyone else voted.' ?>
        </p></div>
      <?php endif; ?>

    <?php else: ?>
      <?php if (!$list): ?>
        <div class="empty">No polls yet. Check back soon.</div>
      <?php else: ?>
        <div class="pl-grid">
        <?php foreach ($list as $p): $s = pollState($p); ?>
          <a class="pl-card" href="polls.php?id=<?= (int)$p['id'] ?>">
            <div class="pl-meta">
              <span class="pl-badge <?= $s ?>"><?= e(pollStateLabel($s)) ?></span>
              <?php if (isset($votedIds[(int)$p['id']])): ?><span class="pl-badge voted">You voted</span><?php endif; ?>
            </div>
            <h3><?= e($p['question']) ?></h3>
            <div class="pl-meta">
              <span><?= (int)$p['voters'] ?> <?= (int)$p['voters'] === 1 ? 'vote' : 'votes' ?></span>
              <?php if ($s === 'open' && $p['closes_at']): ?><span>&middot; closes <?= e(date('d M, g:i A', strtotime($p['closes_at']))) ?></span><?php endif; ?>
            </div>
          </a>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php require 'includes/footer.php'; ?>