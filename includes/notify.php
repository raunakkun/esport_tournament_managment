<?php
// includes/notify.php - notification helpers (admin sending + user reading)

function notifyReady(PDO $pdo): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $pdo->query("SELECT 1 FROM notifications LIMIT 1");
        $pdo->query("SELECT 1 FROM notification_recipients LIMIT 1");
        $col = $pdo->query("SHOW COLUMNS FROM notifications LIKE 'audience'")->fetch();
        $ok = $col && strpos((string)$col['Type'], "'selected'") !== false;
    } catch (Throwable $e) { $ok = false; }
    return $ok;
}

const NOTIFY_KINDS = ['info', 'success', 'warning', 'alert'];

/** Only same-site pages like event_details.php?id=3 are allowed as a link. */
function notifySafeLink(?string $l): ?string {
    $l = trim((string)$l);
    if ($l === '') return null;
    return preg_match('~^[A-Za-z0-9_\-]+\.php(\?[A-Za-z0-9_=&%.\-]*)?(#[A-Za-z0-9_\-]*)?$~', $l) ? $l : null;
}

/** Who gets it? Returns a list of user ids. */
function notifyResolveRecipients(PDO $pdo, string $audience, array $userIds, int $eventId, bool $paidOnly): array {
    if ($audience === 'all') {
        return array_map('intval', $pdo->query("SELECT id FROM users WHERE role = 'user'")->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($audience === 'event') {
        $sql = "SELECT DISTINCT b.user_id FROM bookings b JOIN users u ON u.id = b.user_id
                WHERE b.event_id = ? AND u.role = 'user' AND b.booking_status = 'confirmed' AND "
             . ($paidOnly ? "b.payment_status = 'success'" : "b.payment_status <> 'failed'");
        $st = $pdo->prepare($sql);
        $st->execute([$eventId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($audience === 'selected') {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($i) => $i > 0)));
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT id FROM users WHERE role = 'user' AND id IN ($in)");
        $st->execute($ids);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    return [];
}

/**
 * Admin sends a message. $d keys: audience (all|event|selected), event_id, user_ids[], paid_only,
 * title, body, kind, link. Returns ['ok'=>bool, 'msg'=>string, 'count'=>int].
 */
function notifySend(PDO $pdo, array $d, int $adminId): array {
    $audience = (string)($d['audience'] ?? '');
    if (!in_array($audience, ['all', 'event', 'selected'], true)) return ['ok' => false, 'msg' => 'Choose who should receive the notification.', 'count' => 0];

    $title = mb_substr(trim((string)($d['title'] ?? '')), 0, 150);
    $body  = mb_substr(trim((string)($d['body'] ?? '')), 0, 1000);
    if ($title === '' || $body === '') return ['ok' => false, 'msg' => 'Please write a title and a message.', 'count' => 0];

    $kind = in_array($d['kind'] ?? '', NOTIFY_KINDS, true) ? $d['kind'] : 'info';

    $rawLink = trim((string)($d['link'] ?? ''));
    $link = notifySafeLink($rawLink);
    if ($rawLink !== '' && $link === null) return ['ok' => false, 'msg' => 'The link must be a page of this site, like event_details.php?id=3', 'count' => 0];

    $eventId = 0;
    if ($audience === 'event') {
        $eventId = (int)($d['event_id'] ?? 0);
        $st = $pdo->prepare("SELECT id FROM events WHERE id = ?");
        $st->execute([$eventId]);
        if (!$st->fetch()) return ['ok' => false, 'msg' => 'Pick an event.', 'count' => 0];
    }

    $ids = notifyResolveRecipients($pdo, $audience, (array)($d['user_ids'] ?? []), $eventId, !empty($d['paid_only']));
    if (!$ids) return ['ok' => false, 'msg' => 'Nobody matches that audience, so nothing was sent.', 'count' => 0];

    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO notifications (title, body, kind, link, audience, event_id, sent_by) VALUES (?, ?, ?, ?, ?, ?, ?)")
            ->execute([$title, $body, $kind, $link, $audience, $eventId ?: null, $adminId ?: null]);
        $nid = (int)$pdo->lastInsertId();
        foreach (array_chunk($ids, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '(?, ?)'));
            $args = [];
            foreach ($chunk as $uid) { $args[] = $nid; $args[] = $uid; }
            $pdo->prepare("INSERT IGNORE INTO notification_recipients (notification_id, user_id) VALUES $ph")->execute($args);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'msg' => 'Could not send the notification. Please try again.', 'count' => 0];
    }
    $n = count($ids);
    return ['ok' => true, 'msg' => 'Sent to ' . $n . ($n === 1 ? ' member.' : ' members.'), 'count' => $n];
}

/* ---------------- user side ---------------- */

function notifyUnreadCount(PDO $pdo, int $uid): int {
    if (!notifyReady($pdo)) return 0;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM notification_recipients WHERE user_id = ? AND read_at IS NULL");
        $st->execute([$uid]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

function notifyList(PDO $pdo, int $uid, int $limit = 20, int $offset = 0, bool $onlyUnread = false): array {
    if (!notifyReady($pdo)) return [];
    $sql = "SELECT n.id, n.title, n.body, n.kind, n.link, n.created_at, r.read_at
            FROM notification_recipients r JOIN notifications n ON n.id = r.notification_id
            WHERE r.user_id = :u" . ($onlyUnread ? " AND r.read_at IS NULL" : "") . "
            ORDER BY n.id DESC LIMIT :l OFFSET :o";
    $st = $pdo->prepare($sql);
    $st->bindValue(':u', $uid, PDO::PARAM_INT);
    $st->bindValue(':l', $limit, PDO::PARAM_INT);
    $st->bindValue(':o', $offset, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

function notifyTotal(PDO $pdo, int $uid, bool $onlyUnread = false): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM notification_recipients WHERE user_id = ?" . ($onlyUnread ? " AND read_at IS NULL" : ""));
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

function notifyMarkRead(PDO $pdo, int $uid, int $nid): void {
    $pdo->prepare("UPDATE notification_recipients SET read_at = COALESCE(read_at, NOW()) WHERE user_id = ? AND notification_id = ?")->execute([$uid, $nid]);
}
function notifyMarkAllRead(PDO $pdo, int $uid): void {
    $pdo->prepare("UPDATE notification_recipients SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL")->execute([$uid]);
}
function notifyDismiss(PDO $pdo, int $uid, int $nid): void {
    $pdo->prepare("DELETE FROM notification_recipients WHERE user_id = ? AND notification_id = ?")->execute([$uid, $nid]);
}
function notifyClearRead(PDO $pdo, int $uid): void {
    $pdo->prepare("DELETE FROM notification_recipients WHERE user_id = ? AND read_at IS NOT NULL")->execute([$uid]);
}

function notifyAgo(string $ts): string {
    $t = strtotime($ts); if (!$t) return '';
    $d = time() - $t;
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . ' min ago';
    if ($d < 86400) return floor($d / 3600) . ' h ago';
    if ($d < 86400 * 7) return floor($d / 86400) . ' d ago';
    return date('d M Y', $t);
}

/** One notification card. $actions = show mark-read / delete buttons (needs csrfField()). */
function notifyCard(array $n, bool $actions = false): string {
    $unread = empty($n['read_at']);
    $kind = in_array($n['kind'], NOTIFY_KINDS, true) ? $n['kind'] : 'info';
    $id = (int)$n['id'];
    $h  = '<article class="nt-item nt-' . $kind . ($unread ? ' is-unread' : '') . '">';
    $h .= '<span class="nt-dot" aria-hidden="true"></span><div class="nt-main">';
    $h .= '<div class="nt-top"><strong>' . e($n['title']) . '</strong>' . ($unread ? '<span class="nt-new">New</span>' : '') . '<time>' . e(notifyAgo($n['created_at'])) . '</time></div>';
    $h .= '<p>' . nl2br(e($n['body'])) . '</p>';
    $h .= '<div class="nt-actions">';
    if (notifySafeLink($n['link'])) $h .= '<a class="btn btn-primary btn-sm" href="notifications.php?open=' . $id . '">Open</a>';
    if ($actions) {
        if ($unread) $h .= '<form method="POST">' . csrfField() . '<input type="hidden" name="nid" value="' . $id . '"><button class="btn btn-ghost btn-sm" name="mark_read" value="1">Mark as read</button></form>';
        $h .= '<form method="POST">' . csrfField() . '<input type="hidden" name="nid" value="' . $id . '"><button class="btn btn-ghost btn-sm" name="dismiss" value="1">Delete</button></form>';
    }
    $h .= '</div></div></article>';
    return $h;
}

function notifyCss(): void { ?>
<style>
.nt-bell{position:relative;display:inline-flex;align-items:center;gap:.4rem}
.nt-bell svg{width:20px;height:20px}
.nt-badge{position:absolute;top:-6px;right:-8px;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:#ff3b5c;color:#fff;font:700 .68rem/18px inherit;text-align:center;box-shadow:0 0 0 2px #0b0b1e}
.nt-badge[hidden]{display:none}
.nt-bell.nt-ring svg{animation:ntring .8s ease}
@keyframes ntring{0%,100%{transform:rotate(0)}20%{transform:rotate(16deg)}40%{transform:rotate(-14deg)}60%{transform:rotate(10deg)}80%{transform:rotate(-6deg)}}
.nt-list{display:grid;gap:.75rem}
.nt-item{position:relative;display:flex;gap:.85rem;padding:1rem 1.1rem;border-radius:14px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.04)}
.nt-item.is-unread{background:rgba(124,92,255,.12);border-color:rgba(124,92,255,.45)}
.nt-dot{flex:none;width:10px;height:10px;margin-top:.45rem;border-radius:50%;background:#6aa8ff}
.nt-success .nt-dot{background:#2ecc8f}.nt-warning .nt-dot{background:#ffb020}.nt-alert .nt-dot{background:#ff3b5c}
.nt-main{flex:1;min-width:0}
.nt-top{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap}
.nt-top time{margin-left:auto;opacity:.6;font-size:.8rem}
.nt-new{padding:.05rem .45rem;border-radius:999px;background:#ff3b5c;color:#fff;font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em}
.nt-main p{margin:.35rem 0 0;opacity:.9;word-break:break-word}
.nt-actions{display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.7rem}
.nt-actions:empty{display:none}.nt-actions form{margin:0}
.nt-bar{display:flex;gap:.6rem;flex-wrap:wrap;align-items:center;justify-content:space-between;margin-bottom:1rem}
.nt-bar .row{display:flex;gap:.5rem;flex-wrap:wrap}
.nt-toast{position:fixed;right:1rem;bottom:1rem;z-index:9999;max-width:320px;padding:.85rem 1rem;border-radius:12px;background:#17173a;color:#fff;border:1px solid rgba(124,92,255,.6);box-shadow:0 10px 30px rgba(0,0,0,.4);text-decoration:none}
.nt-toast small{display:block;opacity:.7;margin-bottom:.15rem}
</style>
<?php }

function notifyBell(PDO $pdo, int $uid, string $active = ''): string {
    $n = notifyUnreadCount($pdo, $uid);
    $cur = $active === 'notifications' ? ' aria-current="page"' : '';
    return '<a class="nt-bell" id="ntBell" href="notifications.php"' . $cur . ' aria-label="Notifications' . ($n ? ', ' . $n . ' unread' : '') . '">'
         . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>'
         . '<span class="nt-badge" id="ntBadge"' . ($n ? '' : ' hidden') . '>' . ($n > 99 ? '99+' : $n) . '</span></a>';
}

/** Polls api_notifications.php every 30 s, updates the badge and pops a toast for new messages. */
function notifyBellScript(): void { ?>
<script>
(function(){
  var bell=document.getElementById('ntBell'), badge=document.getElementById('ntBadge');
  if(!bell||!badge||!window.fetch) return;
  var last=parseInt(badge.textContent,10)||0;
  function show(n){badge.hidden=n<1;badge.textContent=n>99?'99+':n;}
  function toast(t){
    var a=document.createElement('a');a.className='nt-toast';a.href='notifications.php';
    var s=document.createElement('small');s.textContent='New notification';
    var b=document.createElement('b');b.textContent=t;
    a.appendChild(s);a.appendChild(b);document.body.appendChild(a);
    setTimeout(function(){a.remove();},6000);
  }
  function poll(){
    if(document.hidden) return;
    fetch('api_notifications.php',{credentials:'same-origin',cache:'no-store'})
      .then(function(r){return r.ok?r.json():null;})
      .then(function(d){
        if(!d) return;
        if(d.unread>last){bell.classList.remove('nt-ring');void bell.offsetWidth;bell.classList.add('nt-ring');if(d.latest)toast(d.latest);}
        last=d.unread;show(d.unread);
      }).catch(function(){});
  }
  setInterval(poll,30000);
  document.addEventListener('visibilitychange',function(){if(!document.hidden)poll();});
})();
</script>
<?php }