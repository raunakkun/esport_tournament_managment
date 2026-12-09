<?php
/**
 * Event results helpers: booking lock, participant monitoring, winners, past events.
 * Include AFTER config.php (needs $pdo and e()).
 */

/** True when nobody may book this event any more (manual lock or winners announced). */
function eventIsLocked(array $event): bool {
    return !empty($event['is_locked']) || !empty($event['winner_announced_at']);
}

/** Is this event currently live? */
function eventIsLive(array $ev): bool {
    return !empty($ev['is_live']);
}

/** Live events block booking too (is_locked is also set when going live). */
function eventBlocksBooking(array $ev): bool {
    return eventIsLocked($ev) || eventIsLive($ev);
}

/** Fresh DB check - use this inside book.php / the Razorpay order endpoint. */
function eventBookingClosed(PDO $pdo, int $eventId): bool {
    try {
        $st = $pdo->prepare("SELECT is_locked, winner_announced_at FROM events WHERE id = ?");
        $st->execute([$eventId]);
        $row = $st->fetch();
        return $row ? eventIsLocked($row) : false;
    } catch (PDOException $ex) {
        return false;   // migration not run yet
    }
}

function placeLabel(int $p): string {
    return [1 => '1st', 2 => '2nd', 3 => '3rd'][$p] ?? ($p . 'th');
}

/** Have the migration tables/columns been created? */
function resultsReady(PDO $pdo): bool {
    try {
        $pdo->query("SELECT is_locked, locked_at, winner_announced_at, result_note FROM events LIMIT 1");
        $pdo->query("SELECT id FROM event_participants LIMIT 1");
        return true;
    } catch (PDOException $ex) {
        return false;
    }
}

/**
 * Copy paid, confirmed bookings into event_participants and drop players whose booking
 * was cancelled/failed (never touches a player who already has a placement).
 * If your free events store a different payment_status, change 'success' below.
 */
function syncParticipants(PDO $pdo, int $eventId): void {
    $pdo->prepare("
        INSERT IGNORE INTO event_participants (event_id, user_id, booking_id)
        SELECT event_id, user_id, MIN(id) FROM bookings
        WHERE event_id = ? AND payment_status = 'success' AND booking_status = 'confirmed'
        GROUP BY event_id, user_id
    ")->execute([$eventId]);
    $pdo->prepare("
        DELETE p FROM event_participants p
        LEFT JOIN bookings b ON b.id = p.booking_id
        WHERE p.event_id = ? AND p.placement IS NULL
          AND (b.id IS NULL OR b.payment_status <> 'success' OR b.booking_status <> 'confirmed')
    ")->execute([$eventId]);
}

/** Winners of one event, ordered 1st, 2nd, 3rd. */
function getEventWinners(PDO $pdo, int $eventId): array {
    return getWinnersForEvents($pdo, [$eventId])[$eventId] ?? [];
}

/** [event_id => [winner rows]] for many events in one query. */
function getWinnersForEvents(PDO $pdo, array $eventIds): array {
    $eventIds = array_values(array_unique(array_map('intval', $eventIds)));
    if (!$eventIds) return [];
    try {
        $in = implode(',', array_fill(0, count($eventIds), '?'));
        $st = $pdo->prepare("
            SELECT p.event_id, p.placement, p.prize, p.score, u.full_name
            FROM event_participants p JOIN users u ON u.id = p.user_id
            WHERE p.placement IS NOT NULL AND p.event_id IN ($in)
            ORDER BY p.event_id, p.placement
        ");
        $st->execute($eventIds);
        $map = [];
        foreach ($st->fetchAll() as $r) $map[(int)$r['event_id']][] = $r;
        return $map;
    } catch (PDOException $ex) {
        return [];
    }
}

/** Upcoming events that are still running (winners not announced yet). */
function fetchUpcomingEvents(PDO $pdo): array {
    try {
        return $pdo->query("SELECT * FROM events WHERE event_date > NOW() AND winner_announced_at IS NULL ORDER BY event_date ASC")->fetchAll();
    } catch (PDOException $ex) {
        return $pdo->query("SELECT * FROM events WHERE event_date > NOW() ORDER BY event_date ASC")->fetchAll();
    }
}

/** Past events: date has passed OR winners were announced. Newest first. */
function fetchPastEvents(PDO $pdo, ?int $limit = null): array {
    $lim = $limit ? ' LIMIT ' . (int)$limit : '';
    $players = "(SELECT COUNT(*) FROM bookings b WHERE b.event_id = e.id AND b.payment_status = 'success' AND b.booking_status = 'confirmed') AS players";
    try {
        return $pdo->query("SELECT e.*, $players FROM events e WHERE e.event_date <= NOW() OR e.winner_announced_at IS NOT NULL ORDER BY e.event_date DESC$lim")->fetchAll();
    } catch (PDOException $ex) {
        return $pdo->query("SELECT e.*, $players FROM events e WHERE e.event_date <= NOW() ORDER BY e.event_date DESC$lim")->fetchAll();
    }
}

/** Styles for the winner box and past-event cards (printed once, works on light and dark themes). */
function resultsCss(): void {
    static $done = false;
    if ($done) return;
    $done = true; ?>
<style>
.res-box{margin:1.5rem 0;padding:1.1rem 1.25rem;border:1px solid rgba(128,128,128,.28);border-radius:14px;background:rgba(128,128,128,.07)}
.res-box h3{margin:.2rem 0 .8rem}
.res-podium{display:grid;gap:.6rem}
.res-win{display:flex;align-items:center;gap:.8rem;padding:.7rem .9rem;border-radius:10px;border:1px solid rgba(128,128,128,.25);background:rgba(128,128,128,.06)}
.res-win>div{flex:1;display:flex;flex-direction:column;min-width:0}
.res-rank{display:inline-flex;align-items:center;justify-content:center;flex:none;width:2.6rem;height:2.6rem;border-radius:50%;font-weight:800;font-size:.8rem;color:#1c1c1c;background:#bbb}
.res-win.place-1 .res-rank{background:#f5c542}
.res-win.place-2 .res-rank{background:#c8ced6}
.res-win.place-3 .res-rank{background:#d9915a}
.res-win.place-1{border-color:#f5c54299}
.res-score{font-size:.8rem;opacity:.75;white-space:nowrap}
a.card.res-past{display:block;padding:0;overflow:hidden;color:inherit;text-decoration:none;transition:transform .15s}
a.card.res-past:hover{transform:translateY(-3px)}
.res-banner{height:84px;background:linear-gradient(135deg,hsl(var(--h) 70% 45%),hsl(calc(var(--h) + 50) 70% 32%))}
.res-body{padding:1rem 1.1rem 1.2rem}
.res-body h3{margin:.45rem 0 .3rem;font-size:1.1rem}
.res-tag{display:inline-block;padding:.15rem .55rem;border-radius:999px;font-size:.7rem;font-weight:700;border:1px solid rgba(128,128,128,.4)}
.res-tag.ok{color:#2fb26a;border-color:#2fb26a88;background:#2fb26a1a}
.res-champ{margin-top:.7rem;padding:.55rem .7rem;border-radius:10px;background:rgba(245,197,66,.14);border:1px solid #f5c54255;font-size:.9rem}
</style>
<?php }

/** Winner podium box for public pages. */
function renderWinners(array $winners, ?string $note = null): string {
    if (!$winners) return '';
    $h = '<section class="res-box"><span class="eyebrow">Result</span><h3>Winners</h3><div class="res-podium">';
    foreach ($winners as $w) {
        $p = (int)$w['placement'];
        $h .= '<div class="res-win place-' . $p . '"><span class="res-rank">' . placeLabel($p) . '</span><div><b>' . e($w['full_name']) . '</b>'
            . ($w['prize'] ? '<span class="muted small">' . e($w['prize']) . '</span>' : '') . '</div>'
            . ((int)$w['score'] > 0 ? '<span class="res-score">' . (int)$w['score'] . ' pts</span>' : '') . '</div>';
    }
    $h .= '</div>';
    if ($note) $h .= '<p class="muted small" style="margin:.8rem 0 0">' . nl2br(e($note)) . '</p>';
    return $h . '</section>';
}

/** Cards for the Past events section. $winnersMap comes from getWinnersForEvents(). */
function pastEventCards(array $events, array $winnersMap): string {
    $h = '';
    foreach ($events as $ev) {
        $id = (int)$ev['id'];
        $w = $winnersMap[$id] ?? [];
        $announced = !empty($ev['winner_announced_at']);
        $h .= '<a class="card res-past" href="event_details.php?id=' . $id . '">'
            . '<div class="res-banner" style="--h:' . (($id * 47) % 360) . '"></div><div class="res-body">'
            . '<span class="res-tag ' . ($announced ? 'ok' : '') . '">' . ($announced ? 'Winners announced' : 'Completed') . '</span>'
            . '<h3>' . e($ev['title']) . '</h3>'
            . '<p class="muted small" style="margin:0">' . e(date('d M Y', strtotime($ev['event_date']))) . ' &middot; ' . e($ev['venue']) . ' &middot; ' . (int)($ev['players'] ?? 0) . ' players</p>';
        if ($w) {
            $h .= '<div class="res-champ"><b>' . placeLabel((int)$w[0]['placement']) . ':</b> ' . e($w[0]['full_name'])
                . (count($w) > 1 ? ' <span class="muted small">+' . (count($w) - 1) . ' more on the podium</span>' : '') . '</div>';
        } else {
            $h .= '<p class="muted small" style="margin:.7rem 0 0">Results coming soon.</p>';
        }
        $h .= '</div></a>';
    }
    return $h;
}