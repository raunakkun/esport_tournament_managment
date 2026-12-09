<?php
require_once 'config.php';
require_once 'includes/notify.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');

csrfToken();
verifyCsrf();

$uid = (int)$_SESSION['user_id'];
$ready = notifyReady($pdo);

if ($ready) {
    // Open a notification: mark it read, then go to its link
    if (isset($_GET['open'])) {
        $nid = (int)$_GET['open'];
        $st = $pdo->prepare("SELECT n.link FROM notification_recipients r JOIN notifications n ON n.id = r.notification_id WHERE r.user_id = ? AND n.id = ?");
        $st->execute([$uid, $nid]);
        $row = $st->fetch();
        if ($row) {
            notifyMarkRead($pdo, $uid, $nid);
            redirect(notifySafeLink($row['link']) ?: 'notifications.php');
        }
        redirect('notifications.php');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $nid = (int)($_POST['nid'] ?? 0);
        if (isset($_POST['mark_read'])) notifyMarkRead($pdo, $uid, $nid);
        if (isset($_POST['mark_all'])) notifyMarkAllRead($pdo, $uid);
        if (isset($_POST['dismiss'])) notifyDismiss($pdo, $uid, $nid);
        if (isset($_POST['clear_read'])) notifyClearRead($pdo, $uid);
        redirect('notifications.php' . (($_GET['filter'] ?? '') === 'unread' ? '?filter=unread' : ''));
    }
}

$onlyUnread = ($_GET['filter'] ?? '') === 'unread';
$perPage = 20;
$total = $ready ? notifyTotal($pdo, $uid, $onlyUnread) : 0;
$pages = max(1, (int)ceil($total / $perPage));
$page = min($pages, max(1, (int)($_GET['p'] ?? 1)));
$items = $ready ? notifyList($pdo, $uid, $perPage, ($page - 1) * $perPage, $onlyUnread) : [];
$unread = $ready ? notifyUnreadCount($pdo, $uid) : 0;

$pageTitle = 'Notifications'; $active = 'notifications';
require 'includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <span class="eyebrow">Inbox</span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.8rem)">Your <span class="grad-text">notifications</span></h1>
  </div>
</section>

<section class="section" style="padding-top:1.5rem">
  <div class="container">
    <?php if (!$ready): ?>
      <div class="empty">Notifications are not set up yet.</div>
    <?php else: ?>
      <div class="nt-bar">
        <div class="row">
          <a class="btn <?= $onlyUnread ? 'btn-ghost' : 'btn-primary' ?> btn-sm" href="notifications.php">All</a>
          <a class="btn <?= $onlyUnread ? 'btn-primary' : 'btn-ghost' ?> btn-sm" href="notifications.php?filter=unread">Unread (<?= $unread ?>)</a>
        </div>
        <div class="row">
          <?php if ($unread): ?><form method="POST" style="margin:0"><?= csrfField() ?><button class="btn btn-ghost btn-sm" name="mark_all" value="1">Mark all as read</button></form><?php endif; ?>
          <?php if ($total > $unread || ($onlyUnread && notifyTotal($pdo, $uid) > $unread)): ?><form method="POST" style="margin:0" onsubmit="return confirm('Delete all read notifications?');"><?= csrfField() ?><button class="btn btn-ghost btn-sm" name="clear_read" value="1">Clear read</button></form><?php endif; ?>
        </div>
      </div>

      <?php if (!$items): ?>
        <div class="empty"><?= $onlyUnread ? 'You are all caught up.' : 'No notifications yet. Messages from the club admins will show up here.' ?></div>
      <?php else: ?>
        <div class="nt-list"><?php foreach ($items as $n) echo notifyCard($n, true); ?></div>
        <?php if ($pages > 1): ?>
          <div class="nt-bar" style="margin-top:1.25rem;justify-content:center">
            <?php $q = $onlyUnread ? 'filter=unread&amp;' : ''; ?>
            <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="notifications.php?<?= $q ?>p=<?= $page - 1 ?>">&larr; Newer</a><?php endif; ?>
            <span class="muted small">Page <?= $page ?> of <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="notifications.php?<?= $q ?>p=<?= $page + 1 ?>">Older &rarr;</a><?php endif; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php require 'includes/footer.php'; ?>