<?php
require_once 'config.php';
require_once 'includes/club_config.php';
require_once 'includes/icons.php';
require_once 'includes/event_results.php';
require_once 'includes/ticket_release.php';
require_once 'includes/registration_fee.php';
require_once 'includes/notify.php';
require_once 'includes/polls.php';
if (!isLoggedIn() || !isAdmin()) redirect('login.php');

csrfToken();
verifyCsrf();

$views = ['dashboard', 'events', 'monitor', 'tickets', 'users', 'payments', 'clips', 'notifications', 'polls'];
$view = in_array($_GET['view'] ?? '', $views, true) ? $_GET['view'] : 'dashboard';

$range = (int)($_GET['range'] ?? 14);
if (!in_array($range, [7, 14, 30, 90], true)) $range = 14;

$message = $_SESSION['flash'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'ok';
unset($_SESSION['flash'], $_SESSION['flash_type']);

function flash(string $msg, string $to, string $type = 'ok'): void {
    $_SESSION['flash'] = $msg;
    $_SESSION['flash_type'] = $type;
    redirect('admin.php?view=' . $to);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ---- Events ----
    if (isset($_POST['create_event'])) {
        $total_seats = intval($_POST['total_seats']);
        $title = clean($_POST['title'] ?? '');
        if ($title === '' || $total_seats < 1 || !strtotime($_POST['event_date'] ?? '')) {
            flash('Please give the event a title, a valid date and at least 1 seat.', 'events', 'warn');
        }
        $stmt = $pdo->prepare("INSERT INTO events (title, description, event_date, venue, total_seats, available_seats, price) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$title, clean($_POST['description'] ?? ''), $_POST['event_date'], clean($_POST['venue'] ?? ''), $total_seats, $total_seats, max(0, floatval($_POST['price']))]);
        flash('Event created!', 'events');
    }
    if (isset($_POST['delete_event'])) {
        $pdo->prepare("DELETE FROM events WHERE id = ?")->execute([intval($_POST['event_id'])]);
        flash('Event deleted.', 'events');
    }

    // ---- Event monitoring, winners, booking lock and LIVE ----
    $monitorActions = ['sync_players', 'update_player', 'lock_event', 'unlock_event', 'announce_winners', 'revoke_winners', 'go_live', 'end_live'];
    if (array_intersect($monitorActions, array_keys($_POST))) {
        $eid = intval($_POST['event_id'] ?? 0);
        $to  = 'monitor&event=' . $eid;
        if (!resultsReady($pdo)) flash('Run migration_event_results.sql first.', 'monitor', 'warn');
        $st = $pdo->prepare("SELECT * FROM events WHERE id = ?");
        $st->execute([$eid]);
        $evRow = $st->fetch();
        if (!$evRow) flash('Event not found.', 'monitor', 'warn');
        $announced = !empty($evRow['winner_announced_at']);
        $isLive = !empty($evRow['is_live']);

        if (isset($_POST['sync_players'])) {
            if ($announced) flash('Results are final. Revoke the announcement to change players.', $to, 'warn');
            syncParticipants($pdo, $eid);
            flash('Player list refreshed from paid bookings.', $to);
        }
        if (isset($_POST['update_player'])) {
            if ($announced) flash('Results are final. Revoke the announcement to edit players.', $to, 'warn');
            $status = $_POST['status'] ?? '';
            if (!in_array($status, ['registered', 'checked_in', 'absent', 'disqualified'], true)) flash('Invalid status.', $to, 'warn');
            $score = max(0, min(1000000, intval($_POST['score'] ?? 0)));
            $pdo->prepare("UPDATE event_participants
                           SET status = ?, score = ?, checked_in_at = IF(? = 'checked_in', COALESCE(checked_in_at, NOW()), NULL)
                           WHERE id = ? AND event_id = ?")
                ->execute([$status, $score, $status, intval($_POST['participant_id'] ?? 0), $eid]);
            flash('Player updated.', $to);
        }
        if (isset($_POST['lock_event'])) {
            $pdo->prepare("UPDATE events SET is_locked = 1, locked_at = COALESCE(locked_at, NOW()) WHERE id = ?")->execute([$eid]);
            flash('Booking is locked. Nobody can book this event now.', $to);
        }
        if (isset($_POST['unlock_event'])) {
            if ($announced) flash('Winners are announced. Revoke the result to reopen booking.', $to, 'warn');
            if ($isLive) flash('Event is live. End the live stream to reopen booking.', $to, 'warn');
            $pdo->prepare("UPDATE events SET is_locked = 0, locked_at = NULL WHERE id = ?")->execute([$eid]);
            flash('Booking reopened.', $to);
        }
        if (isset($_POST['go_live'])) {
            $url = trim($_POST['live_url'] ?? '');
            if ($url !== '' && (strlen($url) > 500 || !preg_match('~^https?://~i', $url) || !filter_var($url, FILTER_VALIDATE_URL))) {
                flash('Enter a valid http(s) watch link (max 500 characters) or leave it blank.', $to, 'warn');
            }
            if ($announced) flash('Winners are already announced. Revoke the result before going live.', $to, 'warn');
            $pdo->prepare("UPDATE events
                           SET is_live = 1, live_stream_url = ?, live_started_at = NOW(),
                               is_locked = 1, locked_at = COALESCE(locked_at, NOW())
                           WHERE id = ?")
                ->execute([$url !== '' ? $url : null, $eid]);
            flash('🔴 Event is now LIVE. Bookings are closed and players can watch.', $to);
        }
        if (isset($_POST['end_live'])) {
            if ($announced) flash('Winners are announced. Revoke the result to change live status.', $to, 'warn');
            $pdo->prepare("UPDATE events SET is_live = 0, live_stream_url = NULL, live_started_at = NULL, is_locked = 0, locked_at = NULL WHERE id = ?")->execute([$eid]);
            flash('Event ended. Booking is open again.', $to);
        }
        if (isset($_POST['announce_winners'])) {
            if ($announced) flash('Winners are already announced.', $to, 'warn');
            if ($isLive) flash('End the live stream before announcing winners.', $to, 'warn');
            $picks = []; $prizes = [];
            foreach ([1, 2, 3] as $pl) {
                $pid = intval($_POST["place$pl"] ?? 0);
                if ($pid > 0) { $picks[$pl] = $pid; $prizes[$pl] = mb_substr(clean($_POST["prize$pl"] ?? ''), 0, 120); }
            }
            if (!isset($picks[1])) flash('Pick a 1st place winner.', $to, 'warn');
            if (isset($picks[3]) && !isset($picks[2])) flash('Pick a 2nd place before a 3rd place.', $to, 'warn');
            if (count($picks) !== count(array_unique($picks))) flash('One player cannot take two places.', $to, 'warn');

            $in = implode(',', array_fill(0, count($picks), '?'));
            $chk = $pdo->prepare("SELECT id FROM event_participants WHERE event_id = ? AND status IN ('registered','checked_in') AND id IN ($in)");
            $chk->execute(array_merge([$eid], array_values($picks)));
            if (count($chk->fetchAll()) !== count($picks)) flash('A selected player is not eligible (absent or disqualified).', $to, 'warn');

            $note = mb_substr(clean($_POST['result_note'] ?? ''), 0, 500);
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE event_participants SET placement = NULL, prize = NULL WHERE event_id = ?")->execute([$eid]);
                $up = $pdo->prepare("UPDATE event_participants SET placement = ?, prize = ? WHERE id = ? AND event_id = ?");
                foreach ($picks as $pl => $pid) $up->execute([$pl, $prizes[$pl] !== '' ? $prizes[$pl] : null, $pid, $eid]);
                $pdo->prepare("UPDATE events SET is_locked = 1, locked_at = COALESCE(locked_at, NOW()), winner_announced_at = NOW(), result_note = ? WHERE id = ?")
                    ->execute([$note !== '' ? $note : null, $eid]);
                $pdo->commit();
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('Could not save the result. Please try again.', $to, 'warn');
            }
            flash('Winners announced. Booking is now locked for this event.', $to);
        }
        if (isset($_POST['revoke_winners'])) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE event_participants SET placement = NULL, prize = NULL WHERE event_id = ?")->execute([$eid]);
                $pdo->prepare("UPDATE events SET winner_announced_at = NULL, result_note = NULL, is_locked = 0, locked_at = NULL WHERE id = ?")->execute([$eid]);
                $pdo->commit();
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('Could not revoke the result. Please try again.', $to, 'warn');
            }
            flash('Result revoked. Booking is open again.', $to);
        }
    }

    // ---- QR ticket release ----
    if (isset($_POST['release_tickets']) || isset($_POST['hold_tickets'])) {
        $eid = intval($_POST['event_id'] ?? 0);
        $to  = 'tickets&event=' . $eid;
        if (!ticketsReady($pdo)) flash('Run migration_ticket_release.sql first.', 'tickets', 'warn');
        if (isset($_POST['release_tickets'])) {
            $pdo->prepare("UPDATE events SET tickets_released_at = COALESCE(tickets_released_at, NOW()) WHERE id = ?")->execute([$eid]);
            flash('Tickets released. Players can now open their QR ticket.', $to);
        }
        $pdo->prepare("UPDATE events SET tickets_released_at = NULL WHERE id = ?")->execute([$eid]);
        flash('Tickets are hidden again. Players cannot open their QR ticket.', $to);
    }

    // ---- Notifications ----
    if (isset($_POST['send_notification'])) {
        if (!notifyReady($pdo)) flash('Run migration_notifications.sql first.', 'notifications', 'warn');
        $res = notifySend($pdo, [
            'audience'  => $_POST['audience'] ?? '',
            'event_id'  => $_POST['event_id'] ?? 0,
            'user_ids'  => $_POST['user_ids'] ?? [],
            'paid_only' => empty($_POST['include_unpaid']),
            'title'     => $_POST['title'] ?? '',
            'body'      => $_POST['body'] ?? '',
            'kind'      => $_POST['kind'] ?? 'info',
            'link'      => $_POST['link'] ?? '',
        ], (int)$_SESSION['user_id']);
        flash($res['msg'], 'notifications', $res['ok'] ? 'ok' : 'warn');
    }
    if (isset($_POST['delete_notification'])) {
        if (notifyReady($pdo)) $pdo->prepare("DELETE FROM notifications WHERE id = ?")->execute([intval($_POST['notification_id'] ?? 0)]);
        flash('Notification deleted.', 'notifications');
    }

    // ---- Polls ----
    $pollActions = ['create_poll', 'lock_poll', 'unlock_poll', 'announce_poll', 'revoke_poll', 'delete_poll', 'reset_poll_votes', 'set_poll_close'];
    if (array_intersect($pollActions, array_keys($_POST))) {
        if (!pollsReady($pdo)) flash('Run migration_polls.sql first.', 'polls', 'warn');

        if (isset($_POST['create_poll'])) {
            $res = pollCreate($pdo, [
                'question'     => $_POST['question'] ?? '',
                'description'  => $_POST['description'] ?? '',
                'options'      => $_POST['options'] ?? [],
                'poll_type'    => $_POST['poll_type'] ?? 'single',
                'max_choices'  => $_POST['max_choices'] ?? 0,
                'results_mode' => $_POST['results_mode'] ?? 'live',
                'is_anonymous' => !empty($_POST['is_anonymous']),
                'allow_change' => !empty($_POST['allow_change']),
                'closes_at'    => $_POST['closes_at'] ?? '',
            ], (int)$_SESSION['user_id']);
            if (!$res['ok']) flash($res['msg'], 'polls', 'warn');
            if (!empty($_POST['notify_members']) && notifyReady($pdo)) {
                notifySend($pdo, [
                    'audience' => 'all', 'event_id' => 0, 'user_ids' => [], 'paid_only' => false,
                    'title' => 'New poll', 'body' => mb_substr(clean($_POST['question'] ?? ''), 0, 250),
                    'kind' => 'info', 'link' => 'polls.php?id=' . $res['id'],
                ], (int)$_SESSION['user_id']);
            }
            flash('Poll created. Members can vote now.', 'polls&poll=' . $res['id']);
        }

        $pid = intval($_POST['poll_id'] ?? 0);
        $to  = 'polls&poll=' . $pid;
        $plRow = pollFetch($pdo, $pid);
        if (!$plRow) flash('Poll not found.', 'polls', 'warn');
        $plAnnounced = !empty($plRow['result_announced_at']);

        if (isset($_POST['lock_poll'])) {
            $pdo->prepare("UPDATE polls SET is_locked = 1, locked_at = COALESCE(locked_at, NOW()) WHERE id = ?")->execute([$pid]);
            flash('Voting is locked. Nobody can vote or change a vote now.', $to);
        }
        if (isset($_POST['unlock_poll'])) {
            if ($plAnnounced) flash('The result is announced. Revoke it first to reopen voting.', $to, 'warn');
            if (!empty($plRow['closes_at']) && strtotime($plRow['closes_at']) <= time()) {
                flash('The closing time has already passed. Set a new closing time (or clear it) to reopen voting.', $to, 'warn');
            }
            $pdo->prepare("UPDATE polls SET is_locked = 0, locked_at = NULL WHERE id = ?")->execute([$pid]);
            flash('Voting reopened.', $to);
        }
        if (isset($_POST['set_poll_close'])) {
            if ($plAnnounced) flash('The result is announced. Revoke it first to change the closing time.', $to, 'warn');
            $raw = trim($_POST['closes_at'] ?? '');
            if ($raw === '') {
                $pdo->prepare("UPDATE polls SET closes_at = NULL WHERE id = ?")->execute([$pid]);
                flash('Closing time removed. The poll stays open until you lock it.', $to);
            }
            $ts = strtotime($raw);
            if (!$ts || $ts <= time()) flash('Pick a closing time in the future.', $to, 'warn');
            $pdo->prepare("UPDATE polls SET closes_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s', $ts), $pid]);
            flash('Closing time updated.', $to);
        }
        if (isset($_POST['announce_poll'])) {
            if ($plAnnounced) flash('The result is already announced.', $to, 'warn');
            $note = mb_substr(clean($_POST['result_note'] ?? ''), 0, 500);
            $pdo->prepare("UPDATE polls SET is_locked = 1, locked_at = COALESCE(locked_at, NOW()), result_announced_at = NOW(), result_note = ? WHERE id = ?")
                ->execute([$note !== '' ? $note : null, $pid]);
            if (!empty($_POST['notify_members']) && notifyReady($pdo)) {
                notifySend($pdo, [
                    'audience' => 'all', 'event_id' => 0, 'user_ids' => [], 'paid_only' => false,
                    'title' => 'Poll result announced', 'body' => mb_substr($plRow['question'], 0, 250),
                    'kind' => 'success', 'link' => 'polls.php?id=' . $pid,
                ], (int)$_SESSION['user_id']);
            }
            flash('Result announced. Everyone can see the final numbers and voting is locked.', $to);
        }
        if (isset($_POST['revoke_poll'])) {
            $pdo->prepare("UPDATE polls SET result_announced_at = NULL, result_note = NULL WHERE id = ?")->execute([$pid]);
            flash('Result revoked. Voting is still locked: unlock it to let members vote again.', $to);
        }
        if (isset($_POST['reset_poll_votes'])) {
            if ($plAnnounced) flash('The result is announced. Revoke it first to clear votes.', $to, 'warn');
            $pdo->prepare("DELETE FROM poll_votes WHERE poll_id = ?")->execute([$pid]);
            flash('All votes cleared.', $to);
        }
        if (isset($_POST['delete_poll'])) {
            $pdo->prepare("DELETE FROM polls WHERE id = ?")->execute([$pid]);
            flash('Poll deleted with all its votes.', 'polls');
        }
    }

    // ---- Users ----
    if (isset($_POST['approve_user'])) {
        $pdo->prepare("UPDATE users SET is_verified = 1, otp = NULL WHERE id = ? AND role = 'user'")->execute([intval($_POST['user_id'])]);
        flash('User approved!', 'users');
    }
    if (isset($_POST['deny_user'])) {
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'user'")->execute([intval($_POST['user_id'])]);
        flash('User denied and removed.', 'users');
    }

    // ---- Clips ----
    if (isset($_POST['create_clip'])) {
        $title = mb_substr(clean($_POST['title'] ?? ''), 0, 255);
        $game  = mb_substr(clean($_POST['game'] ?? ''), 0, 100);
        $by    = mb_substr(clean($_POST['submitted_by'] ?? ''), 0, 100);
        $url   = trim($_POST['url'] ?? '');
        if ($title === '' || $game === '' || strlen($url) > 500 || !preg_match('~^https?://~i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            flash('Enter a title, a game and a valid http(s) link (max 500 characters).', 'clips', 'warn');
        }
        try {
            $pdo->prepare("INSERT INTO clips (title, game, url, submitted_by, is_featured) VALUES (?, ?, ?, ?, ?)")
                ->execute([$title, $game, $url, $by ?: null, isset($_POST['is_featured']) ? 1 : 0]);
            flash('Clip added.', 'clips');
        } catch (PDOException $ex) {
            flash('Clips table is missing. Run migration_clips.sql first.', 'clips', 'warn');
        }
    }
    if (isset($_POST['toggle_clip'])) {
        $pdo->prepare("UPDATE clips SET is_featured = 1 - is_featured WHERE id = ?")->execute([intval($_POST['clip_id'])]);
        flash('Clip updated.', 'clips');
    }
    if (isset($_POST['delete_clip'])) {
        $pdo->prepare("DELETE FROM clips WHERE id = ?")->execute([intval($_POST['clip_id'])]);
        flash('Clip deleted.', 'clips');
    }
}

// ---- CSV export: poll votes ----
if (($_GET['export'] ?? '') === 'poll') {
    $xp = pollsReady($pdo) ? pollFetch($pdo, (int)($_GET['poll'] ?? 0)) : null;
    if (!$xp) redirect('admin.php?view=polls');
    $safe = fn($v) => (is_string($v) && $v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="poll_' . (int)$xp['id'] . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($xp['is_anonymous']) {
        fputcsv($out, ['Option', 'Votes']);
        foreach (pollOptions($pdo, (int)$xp['id']) as $o) fputcsv($out, [$safe($o['label']), $o['votes']]);
    } else {
        fputcsv($out, ['Member', 'Email', 'Choice(s)', 'Voted at']);
        $q = $pdo->prepare("
            SELECT u.full_name, u.email, GROUP_CONCAT(o.label ORDER BY o.sort_order SEPARATOR ' | ') AS choices, MAX(v.created_at) AS voted_at
            FROM poll_votes v JOIN users u ON u.id = v.user_id JOIN poll_options o ON o.id = v.option_id
            WHERE v.poll_id = ? GROUP BY u.id, u.full_name, u.email ORDER BY voted_at ASC
        ");
        $q->execute([(int)$xp['id']]);
        foreach ($q->fetchAll() as $r) fputcsv($out, [$safe($r['full_name']), $r['email'], $safe($r['choices']), $r['voted_at']]);
    }
    fclose($out);
    exit;
}

// ---- CSV export: registration fees ----
if (($_GET['export'] ?? '') === 'reg') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="registration_fees_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'User', 'Email', 'Amount', 'Payment ID', 'Paid at']);
    foreach ((regFeeAdminList($pdo) ?? []) as $r) fputcsv($out, [$r['id'], $r['full_name'], $r['email'], $r['amount'], $r['razorpay_payment_id'], $r['paid_at']]);
    fclose($out);
    exit;
}

// ---- CSV export ----
if (isset($_GET['export'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="payments_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Booking ID', 'User', 'Email', 'Event', 'Seats', 'Amount', 'Payment ID', 'Date']);
    $rows = $pdo->query("
        SELECT b.id, u.full_name, u.email, e.title, b.seats_booked, b.total_amount, b.razorpay_payment_id, b.created_at
        FROM bookings b JOIN users u ON b.user_id = u.id JOIN events e ON b.event_id = e.id
        WHERE b.payment_status = 'success' ORDER BY b.created_at DESC
    ")->fetchAll();
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}

// ---- Data ----
$users = $pdo->query("SELECT * FROM users WHERE role = 'user' ORDER BY created_at DESC")->fetchAll();
$events = $pdo->query("SELECT * FROM events ORDER BY event_date DESC")->fetchAll();
$payments = $pdo->query("
    SELECT b.*, u.full_name, u.email, e.title AS event_title
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN events e ON b.event_id = e.id
    WHERE b.payment_status = 'success'
    ORDER BY b.created_at DESC
")->fetchAll();
$clips = fetchClips($pdo, 200);
$regPayments = regFeeAdminList($pdo);          // null = migration not run yet
$regRows     = $regPayments ?? [];
$regCount    = count($regRows);
$regRevenue  = (float) array_sum(array_column($regRows, 'amount'));

// ---- Event monitor data ----
$resultsReady = resultsReady($pdo);
$mon = null; $players = [];
if ($view === 'monitor' && $resultsReady && ($mid = (int)($_GET['event'] ?? 0)) > 0) {
    $st = $pdo->prepare("SELECT * FROM events WHERE id = ?");
    $st->execute([$mid]);
    $mon = $st->fetch() ?: null;
    if ($mon) {
        if (empty($mon['winner_announced_at'])) syncParticipants($pdo, $mid);
        $st = $pdo->prepare("
            SELECT p.*, u.full_name, u.email
            FROM event_participants p JOIN users u ON u.id = p.user_id
            WHERE p.event_id = ?
            ORDER BY p.score DESC, u.full_name ASC
        ");
        $st->execute([$mid]);
        $players = $st->fetchAll();
    }
}

// ---- QR tickets data ----
$ticketsReady = ticketsReady($pdo);
$tk = null; $tkRows = []; $tkCheckedIn = [];
if ($view === 'tickets' && $ticketsReady && ($tid = (int)($_GET['event'] ?? 0)) > 0) {
    $st = $pdo->prepare("SELECT * FROM events WHERE id = ?");
    $st->execute([$tid]);
    $tk = $st->fetch() ?: null;
    if ($tk) {
        $st = $pdo->prepare("
            SELECT b.id, b.seats_booked, b.total_amount, b.created_at, u.full_name, u.email, u.id AS uid
            FROM bookings b JOIN users u ON u.id = b.user_id
            WHERE b.event_id = ? AND b.payment_status = 'success' AND b.booking_status = 'confirmed'
            ORDER BY u.full_name ASC, b.id ASC
        ");
        $st->execute([$tid]);
        $tkRows = $st->fetchAll();
        if (resultsReady($pdo)) {
            $st = $pdo->prepare("SELECT user_id FROM event_participants WHERE event_id = ? AND status = 'checked_in'");
            $st->execute([$tid]);
            $tkCheckedIn = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
        }
    }
}
$paidCount = [];
if ($view === 'tickets' && $ticketsReady) {
    foreach ($pdo->query("SELECT event_id, COUNT(*) c FROM bookings WHERE payment_status='success' AND booking_status='confirmed' GROUP BY event_id")->fetchAll() as $r) $paidCount[(int)$r['event_id']] = (int)$r['c'];
}

// ---- Notifications data ----
$ntReady = false; $ntLog = []; $ntEvPaid = []; $ntEvAll = []; $ntPreselect = 0;
if ($view === 'notifications') {
    $ntReady = notifyReady($pdo);
    if ($ntReady) {
        $ntPreselect = (int)($_GET['to'] ?? 0);
        foreach ($pdo->query("SELECT event_id, COUNT(DISTINCT user_id) c FROM bookings WHERE payment_status='success' AND booking_status='confirmed' GROUP BY event_id")->fetchAll() as $r) $ntEvPaid[(int)$r['event_id']] = (int)$r['c'];
        foreach ($pdo->query("SELECT event_id, COUNT(DISTINCT user_id) c FROM bookings WHERE booking_status='confirmed' AND payment_status<>'failed' GROUP BY event_id")->fetchAll() as $r) $ntEvAll[(int)$r['event_id']] = (int)$r['c'];
        $ntLog = $pdo->query("
            SELECT n.*, e.title AS event_title,
                   (SELECT COUNT(*) FROM notification_recipients r WHERE r.notification_id = n.id) AS total,
                   (SELECT COUNT(*) FROM notification_recipients r WHERE r.notification_id = n.id AND r.read_at IS NOT NULL) AS read_count
            FROM notifications n LEFT JOIN events e ON e.id = n.event_id
            ORDER BY n.id DESC LIMIT 100
        ")->fetchAll();
    }
}

// ---- Polls data ----
$plReady = false; $polls = []; $pl = null; $plOpts = []; $plVoters = []; $plVoterCount = 0;
if ($view === 'polls') {
    $plReady = pollsReady($pdo);
    if ($plReady) {
        $polls = pollFetchAll($pdo);
        if (($plId = (int)($_GET['poll'] ?? 0)) > 0) {
            $pl = pollFetch($pdo, $plId);
            if ($pl) {
                $plOpts = pollOptions($pdo, $plId);
                $plVoterCount = pollVoterCount($pdo, $plId);
                if (!$pl['is_anonymous']) {
                    $st = $pdo->prepare("
                        SELECT u.id, u.full_name, u.email, MAX(v.created_at) AS voted_at,
                               GROUP_CONCAT(o.label ORDER BY o.sort_order SEPARATOR ' | ') AS choices
                        FROM poll_votes v JOIN users u ON u.id = v.user_id JOIN poll_options o ON o.id = v.option_id
                        WHERE v.poll_id = ?
                        GROUP BY u.id, u.full_name, u.email
                        ORDER BY voted_at DESC
                    ");
                    $st->execute([$plId]);
                    $plVoters = $st->fetchAll();
                }
            }
        }
    }
}

$totalRevenue = array_sum(array_column($payments, 'total_amount'));
$pendingUsers = array_values(array_filter($users, fn($u) => !$u['is_verified']));
$pendingCount = count($pendingUsers);
$verifiedCount = count($users) - $pendingCount;

// ---- Analytics ----
$now = time();
$from = strtotime("-{$range} days midnight");
$prevFrom = strtotime('-' . ($range * 2) . ' days midnight');

$revCur = $revPrev = 0.0; $bookCur = $bookPrev = 0;
$daily = [];
for ($d = $range - 1; $d >= 0; $d--) $daily[date('Y-m-d', strtotime("-{$d} days"))] = 0.0;
$byEvent = [];
foreach ($payments as $p) {
    $ts = strtotime($p['created_at']);
    $amt = (float)$p['total_amount'];
    if ($ts >= $from) {
        $revCur += $amt; $bookCur++;
        $k = date('Y-m-d', $ts);
        if (isset($daily[$k])) $daily[$k] += $amt;
    } elseif ($ts >= $prevFrom) {
        $revPrev += $amt; $bookPrev++;
    }
    $t = $p['event_title'];
    $byEvent[$t] = [($byEvent[$t][0] ?? 0) + $amt, ($byEvent[$t][1] ?? 0) + (int)$p['seats_booked']];
}
uasort($byEvent, fn($a, $b) => $b[0] <=> $a[0]);

$newMembers = count(array_filter($users, fn($u) => strtotime($u['created_at']) >= $from));
$upcoming = count(array_filter($events, fn($ev) => strtotime($ev['event_date']) >= $now));
$seatCap = array_sum(array_map(fn($ev) => (int)$ev['total_seats'], $events));
$seatSold = $seatCap - array_sum(array_map(fn($ev) => (int)$ev['available_seats'], $events));
$fillRate = $seatCap > 0 ? (int)round(100 * $seatSold / $seatCap) : 0;
$avgOrder = count($payments) ? $totalRevenue / count($payments) : 0;
$regCur = 0.0;
foreach ($regRows as $r) if (strtotime($r['paid_at'] ?: $r['created_at']) >= $from) $regCur += (float)$r['amount'];
$grandTotal = $totalRevenue + $regRevenue;

$clipsByGame = [];
foreach (($clips ?? []) as $c) $clipsByGame[$c['game']] = ($clipsByGame[$c['game']] ?? 0) + 1;
arsort($clipsByGame);

// ---- View helpers ----
function short_money(float $v): string {
    if ($v >= 10000000) return '₹' . round($v / 10000000, 1) . 'Cr';
    if ($v >= 100000)   return '₹' . round($v / 100000, 1) . 'L';
    if ($v >= 1000)     return '₹' . round($v / 1000, 1) . 'k';
    return '₹' . (int)round($v);
}

function trendBadge(float $cur, float $prev): string {
    if ($prev <= 0) return $cur > 0 ? '<span class="trend up">New</span>' : '<span class="trend flat">No change</span>';
    $pct = ($cur - $prev) / $prev * 100;
    if (abs($pct) < 0.5) return '<span class="trend flat">0%</span>';
    return $pct > 0
        ? '<span class="trend up">▲ ' . round($pct) . '%</span>'
        : '<span class="trend down">▼ ' . round(abs($pct)) . '%</span>';
}

function statCard(string $ico, string $label, string $value, string $foot): void { ?>
    <div class="ad-card ad-stat">
        <div class="top"><span><?= e($label) ?></span><span class="ico"><?= icon($ico, 18) ?></span></div>
        <div class="val"><?= e($value) ?></div>
        <div class="foot"><?= $foot ?></div>
    </div>
<?php }

function chartArea(array $labels, array $vals, string $id): string {
    $n = count($vals);
    if ($n === 0 || array_sum($vals) <= 0) return '<div class="ch-empty">No payments in this period yet.</div>';
    $W = 720; $H = 260; $pl = 52; $pr = 14; $pt = 14; $pb = 28;
    $max = max($vals);
    $mag = pow(10, floor(log10($max))) / 2;
    $top = ceil($max / $mag) * $mag;
    $x = fn($i) => $pl + ($n > 1 ? $i * ($W - $pl - $pr) / ($n - 1) : ($W - $pl - $pr) / 2);
    $y = fn($v) => $pt + ($H - $pt - $pb) * (1 - $v / $top);
    $svg = '<svg class="ch" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Revenue per day">';
    $svg .= '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="area-stop-a"/><stop offset="1" class="area-stop-b"/></linearGradient></defs>';
    for ($g = 0; $g <= 4; $g++) {
        $gy = $y($top * $g / 4);
        $svg .= '<line class="grid" x1="' . $pl . '" x2="' . ($W - $pr) . '" y1="' . $gy . '" y2="' . $gy . '"/>';
        $svg .= '<text x="' . ($pl - 8) . '" y="' . ($gy + 4) . '" text-anchor="end">' . e(short_money($top * $g / 4)) . '</text>';
    }
    $step = max(1, (int)ceil($n / 7));
    foreach ($labels as $i => $lb) {
        if ($i % $step === 0) $svg .= '<text x="' . $x($i) . '" y="' . ($H - 8) . '" text-anchor="middle">' . e($lb) . '</text>';
    }
    $line = ''; foreach ($vals as $i => $v) $line .= ($i ? 'L' : 'M') . round($x($i), 1) . ' ' . round($y($v), 1);
    $svg .= '<path d="' . $line . 'L' . round($x($n - 1), 1) . ' ' . ($H - $pb) . 'L' . round($x(0), 1) . ' ' . ($H - $pb) . 'Z" fill="url(#' . $id . ')"/>';
    $svg .= '<path class="line" d="' . $line . '"/>';
    foreach ($vals as $i => $v) {
        $svg .= '<g class="pt"><circle class="hit" cx="' . $x($i) . '" cy="' . $y($v) . '" r="12"/><circle class="dot" cx="' . $x($i) . '" cy="' . $y($v) . '" r="4"/><title>'
              . e($labels[$i]) . ': ₹' . number_format($v, 2) . '</title></g>';
    }
    return $svg . '</svg>';
}

function chartDonut(array $parts, string $centre, string $sub): string {
    $total = array_sum(array_column($parts, 1));
    $svg = '<div class="donut-wrap"><svg class="donut" viewBox="0 0 42 42" role="img" aria-label="' . e($sub) . '"><circle class="track" cx="21" cy="21" r="15.915"/>';
    $off = 0;
    if ($total > 0) foreach ($parts as [$lb, $v, $c]) {
        $pct = $v / $total * 100;
        if ($pct <= 0) continue;
        $svg .= '<circle class="seg c' . $c . '" cx="21" cy="21" r="15.915" stroke-dasharray="' . round($pct, 2) . ' ' . round(100 - $pct, 2) . '" stroke-dashoffset="' . (-round($off, 2)) . '" transform="rotate(-90 21 21)"><title>' . e($lb) . ': ' . (int)$v . '</title></circle>';
        $off += $pct;
    }
    $svg .= '<text x="21" y="22.5">' . e($centre) . '</text><text class="sub" x="21" y="27">' . e($sub) . '</text></svg><ul class="legend">';
    foreach ($parts as [$lb, $v, $c]) $svg .= '<li><i class="sw c' . $c . '"></i>' . e($lb) . '<b class="num">' . (int)$v . '</b></li>';
    return $svg . '</ul></div>';
}

function hbars(array $rows): string {
    if (!$rows) return '<div class="ad-empty">Nothing to show yet.</div>';
    $h = '<ul class="hbars">';
    foreach ($rows as [$lb, $val, $pct, $c]) {
        $h .= '<li class="c' . $c . '"><div class="row"><span>' . e($lb) . '</span><span>' . e($val) . '</span></div><div class="bar"><i style="width:' . max(2, min(100, (int)$pct)) . '%"></i></div></li>';
    }
    return $h . '</ul>';
}

function eventBadges(array $ev): string {
    $h = '';
    if (eventIsLive($ev)) $h .= ' <span class="ad-badge danger">● LIVE</span>';
    if (!empty($ev['winner_announced_at'])) $h .= ' <span class="ad-badge success">Winners announced</span>';
    if (eventIsLocked($ev) && !eventIsLive($ev)) $h .= ' <span class="ad-badge warning">Booking locked</span>';
    if (!empty($ev['tickets_released_at'])) $h .= ' <span class="ad-badge info">Tickets released</span>';
    return $h;
}

function evAction(int $eid, string $name, string $label, string $cls, string $confirm = ''): void { ?>
    <form method="POST"<?= $confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\');"' : '' ?>><?= csrfField() ?><input type="hidden" name="event_id" value="<?= $eid ?>">
        <button class="ad-btn <?= e($cls) ?> sm" name="<?= e($name) ?>" value="1"><?= e($label) ?></button></form>
<?php }

function searchBox(string $target): void { ?>
    <label class="ad-search"><svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input class="ad-input" type="search" placeholder="Filter rows" data-filter="<?= e($target) ?>" aria-label="Filter rows"><kbd>/</kbd></label>
<?php }

function rangeTabs(string $view, int $range): void { ?>
    <nav class="ad-tabs" aria-label="Date range">
    <?php foreach ([7 => '7 days', 14 => '14 days', 30 => '30 days', 90 => '90 days'] as $r => $lb): ?>
        <a href="admin.php?view=<?= e($view) ?>&amp;range=<?= $r ?>" <?= $r === $range ? 'aria-current="true"' : '' ?>><?= $lb ?></a>
    <?php endforeach; ?>
    </nav>
<?php }

function userActions(array $u): void {
    $notifyBtn = '<a class="ad-btn ghost sm" href="admin.php?view=notifications&amp;to=' . (int)$u['id'] . '">Notify</a>';
    if ($u['is_verified']) { echo '<div class="ad-actions"><span class="ad-badge success">Verified</span>' . $notifyBtn . '</div>'; return; } ?>
    <div class="ad-actions">
    <?= $notifyBtn ?>
    <?php if ($u['verification_type'] === 'email'): ?>
        <span class="muted small">Auto OTP sent to user</span>
    <?php elseif ($u['verification_type'] === 'paid'): ?>
        <span class="muted small"><?= !empty($u['email_verified']) ? 'Email verified · awaiting ₹' . e(REG_FEE_INR) . ' payment' : 'Email not verified yet' ?></span>
    <?php else: ?>
        <form method="POST"><?= csrfField() ?><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="ad-btn success sm" name="approve_user" value="1"><?= icon('check', 14) ?> Approve</button></form>
        <form method="POST" onsubmit="return confirm('Deny and remove this user?');"><?= csrfField() ?><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="ad-btn danger sm" name="deny_user" value="1">Deny</button></form>
    <?php endif; ?>
    </div>
<?php }

function whoCell(array $u): void { ?>
    <div class="who"><span class="ad-avatar"><?= e(strtoupper(substr($u['full_name'], 0, 1))) ?></span>
        <div><b><?= e($u['full_name']) ?></b><span><?= e($u['email']) ?></span></div></div>
<?php }

function pollBadges(array $p): string {
    $s = pollState($p);
    $cls = ['open' => 'success', 'locked' => 'warning', 'closed' => 'warning', 'announced' => 'info'][$s] ?? 'primary';
    $h = '<span class="ad-badge ' . $cls . '">' . e(pollStateLabel($s)) . '</span>';
    if ($p['poll_type'] === 'multiple') $h .= ' <span class="ad-badge">Up to ' . (int)$p['max_choices'] . ' choices</span>';
    if ($p['is_anonymous']) $h .= ' <span class="ad-badge">Anonymous</span>';
    if ($p['results_mode'] === 'after_announce') $h .= ' <span class="ad-badge">Results hidden</span>';
    return $h;
}

function plAction(int $pid, string $name, string $label, string $cls, string $confirm = ''): void { ?>
    <form method="POST"<?= $confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\');"' : '' ?>><?= csrfField() ?><input type="hidden" name="poll_id" value="<?= $pid ?>">
        <button class="ad-btn <?= e($cls) ?> sm" name="<?= e($name) ?>" value="1"><?= e($label) ?></button></form>
<?php }

require 'includes/admin_top.php';
?>

<?php if ($view === 'dashboard'): ?>
  <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-bottom:1.25rem">
    <p class="muted">Showing the last <b style="color:var(--ad-text)"><?= $range ?> days</b> compared with the <?= $range ?> days before.</p>
    <?php rangeTabs('dashboard', $range); ?>
  </div>

  <div class="ad-stats">
    <?php
    statCard('rupee', 'Revenue', '₹' . number_format($revCur, 2), trendBadge($revCur, $revPrev) . ' <span>₹' . number_format($totalRevenue, 0) . ' all time</span>');
    statCard('check', 'Bookings', (string)$bookCur, trendBadge($bookCur, $bookPrev) . ' <span>avg ₹' . number_format($avgOrder, 0) . ' per booking</span>');
    statCard('users', 'Members', (string)count($users), '<span class="trend ' . ($newMembers ? 'up' : 'flat') . '">+' . $newMembers . '</span> <span>joined in this period</span>');
    statCard('calendar', 'Seat fill rate', $fillRate . '%', '<span><b>' . $seatSold . '</b> of ' . $seatCap . ' seats · ' . $upcoming . ' upcoming</span>');
    statCard('rupee', 'Registration fees', '₹' . number_format($regRevenue, 2), '<span><b>' . $regCount . '</b> paid sign-ups · ₹' . e(REG_FEE_INR) . ' each</span>');
    ?>
  </div>

  <div class="ad-grid cols-2">
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Revenue</h6><small>Daily successful payments, last <?= $range ?> days</small></div>
        <span class="ad-badge primary num"><?= e('₹' . number_format($revCur, 0)) ?></span></div>
      <div class="ad-body pad"><?= chartArea(array_map(fn($d) => date('d M', strtotime($d)), array_keys($daily)), array_values($daily), 'rev' . $range) ?></div>
    </div>
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Member verification</h6><small>Verified vs waiting for review</small></div></div>
      <div class="ad-body pad">
        <?= chartDonut([['Verified', $verifiedCount, 2], ['Pending', $pendingCount, 3]], (string)count($users), 'members') ?>
      </div>
    </div>
  </div>

  <div class="ad-grid even">
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Top events by revenue</h6><small>All time, successful payments</small></div></div>
      <div class="ad-body pad">
        <?php $topRev = $byEvent ? max(array_column($byEvent, 0)) : 1; $rows = [];
        foreach (array_slice($byEvent, 0, 5, true) as $t => [$rv, $st]) $rows[] = [$t, '₹' . number_format($rv, 0) . ' · ' . $st . ' seats', $topRev > 0 ? 100 * $rv / $topRev : 0, 1];
        echo hbars($rows); ?>
      </div>
    </div>
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Seats filled</h6><small>Most recent events</small></div><a class="ad-btn ghost sm" href="admin.php?view=events">Manage events</a></div>
      <div class="ad-body pad">
        <?php $rows = [];
        foreach (array_slice($events, 0, 5) as $ev) { $tot = max(1, (int)$ev['total_seats']); $sold = $tot - (int)$ev['available_seats'];
            $pc = (int)round(100 * $sold / $tot); $rows[] = [$ev['title'], $sold . ' / ' . $tot . ' (' . $pc . '%)', $pc, $pc >= 90 ? 5 : ($pc >= 60 ? 3 : 2)]; }
        echo hbars($rows); ?>
      </div>
    </div>
  </div>

  <div class="ad-grid cols-2">
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Recent payments</h6><small>Latest 5 successful bookings</small></div><a class="ad-btn ghost sm" href="admin.php?view=payments">View all</a></div>
      <div class="ad-body ad-table-wrap">
        <?php if (!$payments): ?><div class="ad-empty">No successful payments yet.</div><?php else: ?>
        <table class="ad-table"><thead><tr><th>Member</th><th>Event</th><th>Amount</th><th>Date</th></tr></thead><tbody>
          <?php foreach (array_slice($payments, 0, 5) as $p): ?>
            <tr><td><?php whoCell(['full_name' => $p['full_name'], 'email' => $p['email']]); ?></td>
                <td><?= e($p['event_title']) ?></td><td class="num"><b>₹<?= number_format($p['total_amount'], 2) ?></b></td>
                <td class="muted small"><?= e($p['created_at']) ?></td></tr>
          <?php endforeach; ?>
        </tbody></table><?php endif; ?>
      </div>
    </div>

    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Awaiting verification</h6><small><?= $pendingCount ?> pending · unverified accounts expire after 48 h</small></div><a class="ad-btn ghost sm" href="admin.php?view=users">Members</a></div>
      <div class="ad-body ad-table-wrap">
        <?php if (!$pendingUsers): ?><div class="ad-empty">Everyone is verified.</div><?php else: ?>
        <table class="ad-table" style="min-width:420px"><tbody>
          <?php foreach (array_slice($pendingUsers, 0, 5) as $u): ?>
            <tr><td><?php whoCell($u); ?></td><td><?php userActions($u); ?></td></tr>
          <?php endforeach; ?>
        </tbody></table><?php endif; ?>
      </div>
    </div>
  </div>

<?php elseif ($view === 'events'): ?>
  <div class="ad-card has-head">
    <div class="ad-head"><div><h6>Create event</h6><small>Seats start fully available</small></div></div>
    <form class="ad-pad ad-form" method="POST">
      <?= csrfField() ?><input type="hidden" name="create_event" value="1">
      <div class="ad-field"><label for="t">Title</label><input class="ad-input" id="t" type="text" name="title" required></div>
      <div class="ad-field"><label for="v">Venue</label><input class="ad-input" id="v" type="text" name="venue" required></div>
      <div class="ad-field"><label for="d">Date &amp; time</label><input class="ad-input" id="d" type="datetime-local" name="event_date" required></div>
      <div class="ad-field"><label for="s">Total seats</label><input class="ad-input" id="s" type="number" name="total_seats" min="1" required></div>
      <div class="ad-field"><label for="p">Price (₹)</label><input class="ad-input" id="p" type="number" step="0.01" name="price" min="0" required></div>
      <div class="ad-field full"><label for="ds">Description</label><textarea class="ad-input" id="ds" name="description" rows="3"></textarea></div>
      <div class="full"><button class="ad-btn primary" type="submit"><?= icon('plus', 16) ?> Create event</button></div>
    </form>
  </div>

  <div class="ad-card has-head">
    <div class="ad-head"><div><h6>All events (<?= count($events) ?>)</h6><small><?= $upcoming ?> upcoming · <?= $fillRate ?>% of seats filled overall</small></div><?php searchBox('#tbl-events'); ?></div>
    <div class="ad-body ad-table-wrap">
      <?php if (!$events): ?><div class="ad-empty">No events yet. Create your first one above.</div><?php else: ?>
      <table class="ad-table" id="tbl-events"><thead><tr><th>Event</th><th>Date</th><th>Venue</th><th>Seats filled</th><th>Price</th><th></th></tr></thead><tbody>
      <?php foreach ($events as $ev): $tot = max(1, (int)$ev['total_seats']); $pct = (int)round(100 * ($tot - $ev['available_seats']) / $tot); $past = strtotime($ev['event_date']) < $now; ?>
        <tr>
          <td><b><?= e($ev['title']) ?></b> <?= $past ? '<span class="ad-badge">Past</span>' : '<span class="ad-badge info">Upcoming</span>' ?><?= eventBadges($ev) ?><br><span class="muted small">#<?= (int)$ev['id'] ?></span></td>
          <td class="num"><?= e($ev['event_date']) ?></td><td><?= e($ev['venue']) ?></td>
          <td><div class="ad-meter" role="img" aria-label="<?= $pct ?>% filled"><i style="width:<?= $pct ?>%"></i></div>
              <span class="muted small num"><?= (int)$ev['total_seats'] - (int)$ev['available_seats'] ?> / <?= (int)$ev['total_seats'] ?> · <?= $pct ?>%</span></td>
          <td class="num">₹<?= e(money($ev['price'])) ?></td>
          <td><div class="ad-actions"><a class="ad-btn info sm" href="admin.php?view=monitor&amp;event=<?= (int)$ev['id'] ?>"><?= icon('users', 14) ?> Monitor</a>
              <a class="ad-btn ghost sm" href="admin.php?view=tickets&amp;event=<?= (int)$ev['id'] ?>">QR tickets</a>
              <form method="POST" onsubmit="return confirm('Delete this event? All bookings will also be removed.');"><?= csrfField() ?>
              <input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
              <button class="ad-btn danger sm" name="delete_event" value="1"><?= icon('trash', 14) ?> Delete</button></form></div></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table><?php endif; ?>
    </div>
  </div>

<?php elseif ($view === 'monitor'): ?>
  <?php if (!$resultsReady): ?>
    <div class="ad-alert warn"><?= icon('alert', 20) ?><div>The event results tables do not exist yet. Run <code>migration_event_results.sql</code> on your database, then reload.</div></div>

  <?php elseif (!$mon): ?>
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Event monitor</h6><small>Pick an event to manage its players, lock booking, go live and announce winners</small></div><?php searchBox('#tbl-monitor'); ?></div>
      <div class="ad-body ad-table-wrap">
        <?php if (!$events): ?><div class="ad-empty">No events yet. Create one in the Events tab.</div><?php else: ?>
        <table class="ad-table" id="tbl-monitor"><thead><tr><th>Event</th><th>Date</th><th>Booked</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($events as $ev): ?>
          <tr>
            <td><b><?= e($ev['title']) ?></b><br><span class="muted small">#<?= (int)$ev['id'] ?></span></td>
            <td class="num"><?= e($ev['event_date']) ?></td>
            <td class="num"><?= (int)$ev['total_seats'] - (int)$ev['available_seats'] ?> / <?= (int)$ev['total_seats'] ?></td>
            <td><?= eventBadges($ev) ?: '<span class="muted small">Open</span>' ?></td>
            <td><a class="ad-btn info sm" href="admin.php?view=monitor&amp;event=<?= (int)$ev['id'] ?>">Open monitor</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
      </div>
    </div>

  <?php else:
    $eid = (int)$mon['id'];
    $announced = !empty($mon['winner_announced_at']);
    $locked = eventIsLocked($mon);
    $isLive = eventIsLive($mon);
    $cnt = ['registered' => 0, 'checked_in' => 0, 'absent' => 0, 'disqualified' => 0];
    foreach ($players as $pl) $cnt[$pl['status']]++;
    $statusUi = ['registered' => ['Registered', 'info'], 'checked_in' => ['Checked in', 'success'], 'absent' => ['Absent', 'warning'], 'disqualified' => ['Disqualified', 'danger']];
    $eligible = array_values(array_filter($players, fn($p) => in_array($p['status'], ['registered', 'checked_in'], true)));
    $winnerRows = array_values(array_filter($players, fn($p) => $p['placement'] !== null));
    usort($winnerRows, fn($x, $y) => (int)$x['placement'] <=> (int)$y['placement']);
  ?>
    <p><a href="admin.php?view=monitor" style="text-decoration:underline">&larr; All events</a></p>

    <?php if ($isLive): ?>
      <div class="ad-alert" style="background:hsl(0 72% 55%/.08);border-color:hsl(0 72% 55%/.3);color:hsl(0 90% 76%)">
        <?= icon('play', 20) ?>
        <div><strong>🔴 Tournament is live</strong><?php if (!empty($mon['live_stream_url'])): ?>
          · <a href="<?= e($mon['live_stream_url']) ?>" target="_blank" rel="noopener" style="text-decoration:underline">Watch stream</a><?php endif; ?>
          · started <?= e($mon['live_started_at']) ?></div>
      </div>
    <?php endif; ?>

    <div class="ad-card has-head">
      <div class="ad-head">
        <div><h6><?= e($mon['title']) ?><?= eventBadges($mon) ?></h6><small><?= e($mon['event_date']) ?> &middot; <?= e($mon['venue']) ?> &middot; <?= (int)$mon['total_seats'] - (int)$mon['available_seats'] ?> / <?= (int)$mon['total_seats'] ?> seats booked</small></div>
        <div class="ad-actions">
          <?php if (!$announced): ?>
            <?php evAction($eid, 'sync_players', 'Refresh players', 'ghost'); ?>
            <?php if ($isLive): ?>
              <?php evAction($eid, 'end_live', 'End live', 'danger', 'End the live stream? Booking will reopen.'); ?>
            <?php else: ?>
              <form method="POST" style="display:inline-flex;gap:.4rem;align-items:center;margin:0"><?= csrfField() ?><input type="hidden" name="event_id" value="<?= $eid ?>">
                <input class="ad-input" type="url" name="live_url" placeholder="https://youtu.be/..." maxlength="500" style="min-height:34px;width:200px" aria-label="Watch link (optional)">
                <button class="ad-btn warning sm" name="go_live" value="1" onclick="return confirm('Go live now? Booking will close for this event.');"><?= icon('play', 14) ?> Go live</button>
              </form>
              <?php if ($locked): evAction($eid, 'unlock_event', 'Reopen booking', 'warning', 'Reopen booking for this event?');
                    else: evAction($eid, 'lock_event', 'Lock booking', 'info', 'Lock booking now? Nobody will be able to book this event.'); endif; ?>
            <?php endif; ?>
          <?php else: ?>
            <?php evAction($eid, 'revoke_winners', 'Revoke result', 'danger', 'Revoke the winners and reopen booking for this event?'); ?>
          <?php endif; ?>
          <a class="ad-btn ghost sm" href="event_details.php?id=<?= $eid ?>" target="_blank" rel="noopener">View public page</a>
        </div>
      </div>
    </div>

    <div class="ad-stats">
      <?php
      statCard('users', 'Players', (string)count($players), '<span>from paid bookings</span>');
      statCard('check', 'Checked in', (string)$cnt['checked_in'], '<span>' . $cnt['registered'] . ' still registered</span>');
      statCard('alert', 'Absent', (string)$cnt['absent'], '<span>not eligible to win</span>');
      statCard('shield', 'Disqualified', (string)$cnt['disqualified'], '<span>not eligible to win</span>');
      ?>
    </div>

    <?php if ($announced): ?>
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Announced winners</h6><small>Announced <?= e($mon['winner_announced_at']) ?> &middot; booking is locked</small></div></div>
      <div class="ad-body ad-table-wrap">
        <table class="ad-table"><thead><tr><th>Place</th><th>Player</th><th>Score</th><th>Prize</th></tr></thead><tbody>
        <?php foreach ($winnerRows as $w): ?>
          <tr><td><span class="ad-badge success"><?= e(placeLabel((int)$w['placement'])) ?></span></td>
              <td><?php whoCell($w); ?></td><td class="num"><?= (int)$w['score'] ?></td><td><?= e($w['prize'] ?: '-') ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <?php if ($mon['result_note']): ?><p class="muted small" style="padding:0 1rem 1rem"><?= nl2br(e($mon['result_note'])) ?></p><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Players (<?= count($players) ?>)</h6><small><?= $announced ? 'Results are final' : 'Check players in, enter scores, mark absentees or disqualify' ?></small></div><?php searchBox('#tbl-players'); ?></div>
      <div class="ad-body ad-table-wrap">
        <?php if (!$players): ?><div class="ad-empty">No paid bookings for this event yet.</div><?php else: ?>
        <table class="ad-table" id="tbl-players" style="min-width:760px"><thead><tr><th>#</th><th>Player</th><th>Status</th><th>Score</th><?php if (!$announced): ?><th>Update</th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($players as $i => $pl): [$lbl, $cls] = $statusUi[$pl['status']]; ?>
          <tr>
            <td class="num"><?= $i + 1 ?></td>
            <td><?php whoCell($pl); ?></td>
            <td><span class="ad-badge <?= $cls ?>"><?= $lbl ?></span><?= $pl['placement'] !== null ? ' <span class="ad-badge success">' . e(placeLabel((int)$pl['placement'])) . '</span>' : '' ?></td>
            <td class="num"><b><?= (int)$pl['score'] ?></b></td>
            <?php if (!$announced): ?>
            <td>
              <form method="POST" class="ad-actions"><?= csrfField() ?>
                <input type="hidden" name="event_id" value="<?= $eid ?>"><input type="hidden" name="participant_id" value="<?= (int)$pl['id'] ?>">
                <select class="ad-input" name="status" style="width:auto;min-height:34px" aria-label="Status">
                  <?php foreach ($statusUi as $k => [$kl]): ?><option value="<?= $k ?>"<?= $pl['status'] === $k ? ' selected' : '' ?>><?= $kl ?></option><?php endforeach; ?>
                </select>
                <input class="ad-input" type="number" name="score" min="0" value="<?= (int)$pl['score'] ?>" style="width:90px;min-height:34px" aria-label="Score">
                <button class="ad-btn success sm" name="update_player" value="1"><?= icon('check', 14) ?> Save</button>
              </form>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
      </div>
    </div>

    <?php if (!$announced): ?>
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Announce winners</h6><small>Shows the result on the event page, moves it to Past events and locks booking</small></div></div>
      <?php if ($isLive): ?><div class="ad-empty">End the live stream before announcing winners.</div>
      <?php elseif (!$eligible): ?><div class="ad-empty">No eligible players yet.</div>
      <?php else: ?>
      <form class="ad-pad ad-form" method="POST" onsubmit="return confirm('Announce these winners? Booking will be locked for this event.');">
        <?= csrfField() ?><input type="hidden" name="event_id" value="<?= $eid ?>">
        <?php foreach ([1 => '1st place (required)', 2 => '2nd place (optional)', 3 => '3rd place (optional)'] as $pl => $label): ?>
          <div class="ad-field"><label for="pl<?= $pl ?>"><?= $label ?></label>
            <select class="ad-input" id="pl<?= $pl ?>" name="place<?= $pl ?>"<?= $pl === 1 ? ' required' : '' ?>>
              <option value="">- select player -</option>
              <?php foreach ($eligible as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?> (<?= (int)$p['score'] ?> pts)</option><?php endforeach; ?>
            </select></div>
          <div class="ad-field"><label for="pr<?= $pl ?>">Prize for <?= placeLabel($pl) ?> (optional)</label><input class="ad-input" id="pr<?= $pl ?>" type="text" name="prize<?= $pl ?>" maxlength="120"></div>
        <?php endforeach; ?>
        <div class="ad-field full"><label for="rn">Message with the result (optional)</label><textarea class="ad-input" id="rn" name="result_note" rows="2" maxlength="500"></textarea></div>
        <div class="full"><button class="ad-btn primary" name="announce_winners" value="1" type="submit"><?= icon('star', 16) ?> Announce winners &amp; lock booking</button></div>
      </form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  <?php endif; ?>
<?php elseif ($view === 'tickets'): ?>
  <?php if (!$ticketsReady): ?>
    <div class="ad-alert warn"><?= icon('alert', 20) ?><div>The ticket release column does not exist yet. Run <code>migration_ticket_release.sql</code> on your database, then reload.</div></div>

  <?php elseif (!$tk): ?>
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>QR tickets</h6><small>Players can open their ticket QR only after you release it for their event</small></div><?php searchBox('#tbl-tickets'); ?></div>
      <div class="ad-body ad-table-wrap">
        <?php if (!$events): ?><div class="ad-empty">No events yet. Create one in the Events tab.</div><?php else: ?>
        <table class="ad-table" id="tbl-tickets"><thead><tr><th>Event</th><th>Date</th><th>Paid tickets</th><th>Tickets</th><th></th></tr></thead><tbody>
        <?php foreach ($events as $ev): $rel = ticketsReleased($ev); ?>
          <tr>
            <td><b><?= e($ev['title']) ?></b> <?= eventBadges($ev) ?><br><span class="muted small">#<?= (int)$ev['id'] ?></span></td>
            <td class="num"><?= e($ev['event_date']) ?></td>
            <td class="num"><?= $paidCount[(int)$ev['id']] ?? 0 ?></td>
            <td><?= $rel ? '<span class="ad-badge success">Released</span>' : '<span class="ad-badge warning">Hidden from players</span>' ?></td>
            <td><div class="ad-actions">
              <a class="ad-btn info sm" href="admin.php?view=tickets&amp;event=<?= (int)$ev['id'] ?>">View tickets</a>
              <?php if ($rel): evAction((int)$ev['id'], 'hold_tickets', 'Hide', 'ghost', 'Hide tickets again? Players will not be able to open their QR.');
                    else: evAction((int)$ev['id'], 'release_tickets', 'Release', 'success', 'Release tickets? Every paid player of this event can then open their QR.'); endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
      </div>
    </div>

  <?php else:
    $eid = (int)$tk['id']; $rel = ticketsReleased($tk);
    $nIn = 0; foreach ($tkRows as $r) if (isset($tkCheckedIn[$r['uid']])) $nIn++;
  ?>
    <p><a href="admin.php?view=tickets" style="text-decoration:underline">&larr; All events</a></p>

    <div class="ad-card has-head">
      <div class="ad-head">
        <div><h6><?= e($tk['title']) ?> <?= $rel ? '<span class="ad-badge success">Tickets released</span>' : '<span class="ad-badge warning">Tickets hidden</span>' ?><?= eventBadges($tk) ?></h6>
          <small><?= e($tk['event_date']) ?> &middot; <?= e($tk['venue']) ?><?= $rel ? ' &middot; released ' . e($tk['tickets_released_at']) : '' ?></small></div>
        <div class="ad-actions">
          <?php if ($rel): evAction($eid, 'hold_tickets', 'Hide tickets', 'warning', 'Hide tickets again? Players will not be able to open their QR.');
                else: evAction($eid, 'release_tickets', 'Release tickets to players', 'success', 'Release tickets? Every paid player of this event can then open their QR.'); endif; ?>
        </div>
      </div>
    </div>

    <div class="ad-stats">
      <?php
      statCard('check', 'Paid tickets', (string)count($tkRows), '<span>confirmed bookings</span>');
      statCard('users', 'Checked in', (string)$nIn, '<span>' . max(0, count($tkRows) - $nIn) . ' not yet</span>');
      statCard('shield', 'Visibility', $rel ? 'Released' : 'Hidden', '<span>' . ($rel ? 'players can open their QR' : 'players see "available soon"') . '</span>');
      ?>
    </div>

    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Tickets (<?= count($tkRows) ?>)</h6><small>Open a ticket to see its QR code</small></div><?php searchBox('#tbl-tk'); ?></div>
      <div class="ad-body ad-table-wrap">
        <?php if (!$tkRows): ?><div class="ad-empty">No paid bookings for this event yet.</div><?php else: ?>
        <table class="ad-table" id="tbl-tk"><thead><tr><th>Booking</th><th>Player</th><th>Seats</th><th>Amount</th><th>Check-in</th><th></th></tr></thead><tbody>
        <?php foreach ($tkRows as $r): ?>
          <tr>
            <td class="num">#<?= (int)$r['id'] ?></td>
            <td><?php whoCell($r); ?></td>
            <td class="num"><?= (int)$r['seats_booked'] ?></td>
            <td class="num">₹<?= number_format($r['total_amount'], 2) ?></td>
            <td><?= isset($tkCheckedIn[$r['uid']]) ? '<span class="ad-badge success">Checked in</span>' : '<span class="muted small">Not yet</span>' ?></td>
            <td><a class="ad-btn info sm" href="ticket.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">Open QR ticket</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
<?php elseif ($view === 'users'): ?>
  <div class="ad-grid even">
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Status</h6><small>Verified vs pending members</small></div></div>
      <div class="ad-body pad"><?= chartDonut([['Verified', $verifiedCount, 2], ['Pending', $pendingCount, 3]], (string)count($users), 'members') ?></div>
    </div>
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Verification method</h6><small>How members sign up</small></div></div>
      <div class="ad-body pad">
        <?php $m = []; foreach ($users as $u) $m[$u['verification_type']] = ($m[$u['verification_type']] ?? 0) + 1;
        $parts = []; $ci = 1; foreach ($m as $k => $v) $parts[] = [ucfirst((string)$k), $v, min(5, $ci++)];
        echo chartDonut($parts, (string)count($users), 'members'); ?>
      </div>
    </div>
  </div>

  <div class="ad-card has-head">
    <div class="ad-head"><div><h6>Members (<?= count($users) ?>)</h6><small><?= $pendingCount ?> pending · <?= $newMembers ?> joined in the last <?= $range ?> days</small></div><?php searchBox('#tbl-users'); ?></div>
    <div class="ad-body ad-table-wrap">
      <?php if (!$users): ?><div class="ad-empty">No members yet.</div><?php else: ?>
      <table class="ad-table" id="tbl-users" style="min-width:820px"><thead><tr><th>Member</th><th>Method</th><th>JMI email</th><th>ID card</th><th>Deadline</th><th>Status</th><th>Actions</th></tr></thead><tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><?php whoCell($u); ?></td>
          <td><span class="ad-badge primary"><?= $u['verification_type'] === 'paid' ? 'Paid ₹' . e(REG_FEE_INR) : e($u['verification_type']) ?></span></td>
          <td><?= $u['jmi_email'] ? e($u['jmi_email']) : '-' ?></td>
          <td><?php if ($u['id_card_photo']): ?><a href="<?= e($u['id_card_photo']) ?>" target="_blank" rel="noopener" style="text-decoration:underline">View</a><?php else: ?>-<?php endif; ?></td>
          <td class="muted small num"><?= e($u['verification_deadline']) ?></td>
          <td><?= $u['is_verified'] ? '<span class="ad-badge success">Verified</span>' : '<span class="ad-badge warning">Pending</span>' ?></td>
          <td><?php userActions($u); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table><?php endif; ?>
    </div>
  </div>

<?php elseif ($view === 'payments'): ?>
  <div class="ad-stats">
    <?php
    statCard('rupee', 'Total revenue', '₹' . number_format($totalRevenue, 2), '<span>' . count($payments) . ' successful payments</span>');
    statCard('rupee', 'Last ' . $range . ' days', '₹' . number_format($revCur, 2), trendBadge($revCur, $revPrev) . ' <span>vs previous ' . $range . ' days</span>');
    statCard('check', 'Average booking', '₹' . number_format($avgOrder, 2), '<span>across all payments</span>');
    statCard('rupee', 'Registration fees', '₹' . number_format($regRevenue, 2), '<span>' . $regCount . ' paid sign-ups · ₹' . number_format($regCur, 2) . ' in last ' . $range . ' days</span>');
    statCard('rupee', 'Combined total', '₹' . number_format($grandTotal, 2), '<span>bookings + registration fees</span>');
    ?>
  </div>

  <div class="ad-card has-head">
    <div class="ad-head"><div><h6>Revenue trend</h6><small>Daily successful payments</small></div><?php rangeTabs('payments', $range); ?></div>
    <div class="ad-body pad"><?= chartArea(array_map(fn($d) => date('d M', strtotime($d)), array_keys($daily)), array_values($daily), 'revp' . $range) ?></div>
  </div>

  <div class="ad-card has-head">
    <div class="ad-head">
      <div><h6>Successful payments (<?= count($payments) ?>)</h6><small>₹<?= number_format($totalRevenue, 2) ?> in total</small></div>
      <div class="tools"><?php searchBox('#tbl-pay'); ?><a class="ad-btn ghost sm" href="admin.php?export=1"><?= icon('download', 14) ?> Export CSV</a></div>
    </div>
    <div class="ad-body ad-table-wrap">
      <?php if (!$payments): ?><div class="ad-empty">No successful payments yet.</div><?php else: ?>
      <table class="ad-table" id="tbl-pay" style="min-width:820px"><thead><tr><th>Booking</th><th>Member</th><th>Event</th><th>Seats</th><th>Amount</th><th>Payment ID</th><th>Date</th></tr></thead><tbody>
      <?php foreach ($payments as $p): ?>
        <tr><td class="num">#<?= (int)$p['id'] ?></td>
            <td><?php whoCell(['full_name' => $p['full_name'], 'email' => $p['email']]); ?></td>
            <td><?= e($p['event_title']) ?></td><td class="num"><?= (int)$p['seats_booked'] ?></td>
            <td class="num"><b>₹<?= number_format($p['total_amount'], 2) ?></b></td>
            <td><code><?= e($p['razorpay_payment_id']) ?></code></td>
            <td class="muted small num"><?= e($p['created_at']) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table><?php endif; ?>
    </div>
  </div>

  <div class="ad-card has-head">
    <div class="ad-head">
      <div><h6>Registration fee payments (<?= $regCount ?>)</h6><small>₹<?= number_format($regRevenue, 2) ?> collected · ₹<?= e(REG_FEE_INR) ?> one-time fee for members without a JMI email or ID card</small></div>
      <div class="tools"><?php searchBox('#tbl-reg'); ?><a class="ad-btn ghost sm" href="admin.php?export=reg"><?= icon('download', 14) ?> Export CSV</a></div>
    </div>
    <div class="ad-body ad-table-wrap">
      <?php if ($regPayments === null): ?><div class="ad-alert warn" style="margin:1rem"><?= icon('alert', 20) ?><div>The registration fee table does not exist yet. Run <code>migration_registration_fee.sql</code> on your database, then reload.</div></div>
      <?php elseif (!$regRows): ?><div class="ad-empty">No registration fees paid yet.</div><?php else: ?>
      <table class="ad-table" id="tbl-reg" style="min-width:720px"><thead><tr><th>#</th><th>Member</th><th>Amount</th><th>Payment ID</th><th>Paid at</th></tr></thead><tbody>
      <?php foreach ($regRows as $r): ?>
        <tr><td class="num">#<?= (int)$r['id'] ?></td>
            <td><?php whoCell(['full_name' => $r['full_name'], 'email' => $r['email']]); ?></td>
            <td class="num"><b>₹<?= number_format($r['amount'], 2) ?></b></td>
            <td><code><?= e($r['razorpay_payment_id']) ?></code></td>
            <td class="muted small num"><?= e($r['paid_at']) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table><?php endif; ?>
    </div>
  </div>

<?php elseif ($view === 'notifications'): ?>
  <?php if (!$ntReady): ?>
    <div class="ad-alert warn"><?= icon('alert', 20) ?><div>The notification tables are not ready yet. Run <code>migration_notifications.sql</code> on your database, then reload.</div></div>
  <?php else: ?>
  <div class="ad-card has-head">
    <div class="ad-head"><div><h6>Send a notification</h6><small>Players see it under the bell icon on the site</small></div></div>
    <form class="ad-pad ad-form" method="POST" id="ntForm">
      <?= csrfField() ?><input type="hidden" name="send_notification" value="1">

      <div class="full">
        <label>Send to</label>
        <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:.35rem">
          <label style="display:inline-flex;align-items:center;gap:.45rem"><input type="radio" name="audience" value="all"> All members (<?= count($users) ?>)</label>
          <label style="display:inline-flex;align-items:center;gap:.45rem"><input type="radio" name="audience" value="event"> Players of an event</label>
          <label style="display:inline-flex;align-items:center;gap:.45rem"><input type="radio" name="audience" value="selected" <?= $ntPreselect ? 'checked' : '' ?>> Selected members</label>
        </div>
      </div>

      <div class="full" id="ntEventBox" hidden>
        <div class="ad-field"><label for="ntEvent">Event</label>
          <select class="ad-input" id="ntEvent" name="event_id">
            <option value="">Choose an event...</option>
            <?php foreach ($events as $ev): $eid = (int)$ev['id']; ?>
              <option value="<?= $eid ?>" data-paid="<?= $ntEvPaid[$eid] ?? 0 ?>" data-all="<?= $ntEvAll[$eid] ?? 0 ?>"><?= e($ev['title']) ?> (<?= e(substr($ev['event_date'], 0, 10)) ?>) - <?= $ntEvPaid[$eid] ?? 0 ?> paid</option>
            <?php endforeach; ?>
          </select></div>
        <label style="display:inline-flex;align-items:center;gap:.5rem;min-height:40px"><input type="checkbox" name="include_unpaid" value="1" id="ntUnpaid"> Also include players whose payment is still pending</label>
      </div>

      <div class="full" id="ntPickBox" hidden>
        <label for="ntSearch">Members <small class="muted">(pick one for an individual message, or several for a group)</small></label>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin:.35rem 0">
          <input class="ad-input" id="ntSearch" type="search" placeholder="Search name or email" style="flex:1;min-width:200px">
          <button class="ad-btn ghost sm" type="button" id="ntAll">Select shown</button>
          <button class="ad-btn ghost sm" type="button" id="ntNone">Clear</button>
        </div>
        <div id="ntPick" style="max-height:240px;overflow:auto;border:1px solid rgba(128,128,160,.35);border-radius:10px;padding:.35rem">
          <?php if (!$users): ?><div class="ad-empty">No members yet.</div><?php endif; ?>
          <?php foreach ($users as $u): ?>
            <label class="nt-pick-item" style="display:flex;align-items:center;gap:.6rem;padding:.35rem .5rem;border-radius:8px;cursor:pointer">
              <input type="checkbox" name="user_ids[]" value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === $ntPreselect ? 'checked' : '' ?>>
              <span><b><?= e($u['full_name']) ?></b> <span class="muted small"><?= e($u['email']) ?></span></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="ad-field"><label for="ntTitle">Title</label><input class="ad-input" id="ntTitle" type="text" name="title" maxlength="150" required></div>
      <div class="ad-field"><label for="ntKind">Type</label>
        <select class="ad-input" id="ntKind" name="kind">
          <option value="info">Info</option><option value="success">Good news</option><option value="warning">Warning</option><option value="alert">Urgent</option>
        </select></div>
      <div class="full ad-field"><label for="ntBody">Message <small class="muted" id="ntCount">0 / 1000</small></label>
        <textarea class="ad-input" id="ntBody" name="body" rows="4" maxlength="1000" required></textarea></div>
      <div class="full ad-field"><label for="ntLink">Page to open (optional)</label>
        <input class="ad-input" id="ntLink" type="text" name="link" maxlength="255" list="ntLinks" placeholder="event_details.php?id=3">
        <datalist id="ntLinks"><option value="dashboard.php"><option value="my_bookings.php"><option value="donate.php"><option value="clips.php"><option value="profile.php"><option value="past_events.php"></datalist></div>

      <div class="full" style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
        <button class="ad-btn primary" type="submit"><?= icon('plus', 16) ?> Send notification</button>
        <span class="muted" id="ntSummary">Choose who should get it.</span>
      </div>
    </form>
  </div>

  <div class="ad-card has-head">
    <div class="ad-head"><div><h6>Sent notifications (<?= count($ntLog) ?>)</h6><small>Latest 100 · deleting one removes it from every player's inbox</small></div><?php searchBox('#tbl-nt'); ?></div>
    <div class="ad-body ad-table-wrap">
      <?php if (!$ntLog): ?><div class="ad-empty">Nothing sent yet.</div><?php else: ?>
      <table class="ad-table" id="tbl-nt" style="min-width:760px"><thead><tr><th>Sent</th><th>Message</th><th>Audience</th><th>Read</th><th></th></tr></thead><tbody>
      <?php foreach ($ntLog as $n):
        $tot = (int)$n['total']; $rd = (int)$n['read_count'];
        $aud = $n['audience'] === 'all' ? 'All members' : ($n['audience'] === 'event' ? 'Event: ' . ($n['event_title'] ?: 'deleted event') : ($tot === 1 ? 'Individual' : 'Selected group'));
        $kb = ['info' => 'info', 'success' => 'success', 'warning' => 'warning', 'alert' => 'danger'][$n['kind']] ?? 'info';
      ?>
        <tr>
          <td class="muted small num"><?= e($n['created_at']) ?></td>
          <td><b><?= e($n['title']) ?></b> <span class="ad-badge <?= $kb ?>"><?= e($n['kind']) ?></span><br><span class="muted small"><?= e(mb_strimwidth($n['body'], 0, 110, '...')) ?></span></td>
          <td><?= e($aud) ?><br><span class="muted small"><?= $tot ?> <?= $tot === 1 ? 'member' : 'members' ?></span></td>
          <td class="num"><?= $rd ?> / <?= $tot ?></td>
          <td><form method="POST" onsubmit="return confirm('Delete this notification for everyone who received it?');"><?= csrfField() ?><input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
              <button class="ad-btn danger sm" name="delete_notification" value="1"><?= icon('trash', 14) ?> Delete</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table><?php endif; ?>
    </div>
  </div>

  <script>
  (function () {
    var f = document.getElementById('ntForm'); if (!f) return;
    var evBox = document.getElementById('ntEventBox'), pickBox = document.getElementById('ntPickBox');
    var evSel = document.getElementById('ntEvent'), unpaid = document.getElementById('ntUnpaid');
    var summary = document.getElementById('ntSummary'), total = <?= (int)count($users) ?>;
    var items = [].slice.call(document.querySelectorAll('.nt-pick-item'));
    function aud() { var r = f.querySelector('input[name=audience]:checked'); return r ? r.value : ''; }
    function picked() { return f.querySelectorAll('input[name="user_ids[]"]:checked').length; }
    function count() {
      var a = aud();
      if (a === 'all') return total;
      if (a === 'selected') return picked();
      if (a === 'event') { var o = evSel.options[evSel.selectedIndex]; return o && o.value ? parseInt(o.dataset[unpaid.checked ? 'all' : 'paid'], 10) || 0 : -1; }
      return -1;
    }
    function refresh() {
      var a = aud(); evBox.hidden = a !== 'event'; pickBox.hidden = a !== 'selected';
      var n = count();
      summary.textContent = n < 0 ? 'Choose who should get it.' : 'Will be sent to ' + n + (n === 1 ? ' member.' : ' members.');
    }
    f.addEventListener('change', refresh);
    f.addEventListener('input', function (e) {
      if (e.target.id === 'ntBody') document.getElementById('ntCount').textContent = e.target.value.length + ' / 1000';
    });
    document.getElementById('ntSearch').addEventListener('input', function () {
      var q = this.value.trim().toLowerCase();
      items.forEach(function (li) { li.hidden = q !== '' && li.textContent.toLowerCase().indexOf(q) === -1; });
    });
    document.getElementById('ntAll').addEventListener('click', function () {
      items.forEach(function (li) { if (!li.hidden) li.querySelector('input').checked = true; }); refresh();
    });
    document.getElementById('ntNone').addEventListener('click', function () {
      items.forEach(function (li) { li.querySelector('input').checked = false; }); refresh();
    });
    f.addEventListener('submit', function (e) {
      var n = count();
      if (n < 0) { e.preventDefault(); alert('Choose who should get it.'); return; }
      if (n === 0) { e.preventDefault(); alert('Nobody matches that audience.'); return; }
      if (!confirm('Send this notification to ' + n + (n === 1 ? ' member?' : ' members?'))) e.preventDefault();
    });
    refresh();
  })();
  </script>
  <?php endif; ?>

<?php elseif ($view === 'polls'): ?>
  <?php if (!$plReady): ?>
    <div class="ad-alert warn"><?= icon('alert', 20) ?><div>The poll tables do not exist yet. Run <code>migration_polls.sql</code> on your database, then reload.</div></div>

  <?php elseif ($pl):
    $pid = (int)$pl['id'];
    $plState = pollState($pl);
    $plAnnounced = $plState === 'announced';
    $totalVotes = array_sum(array_map(fn($o) => (int)$o['votes'], $plOpts));
    $plWin = pollWinnerIds($plOpts);
    $turnout = $verifiedCount > 0 ? (int)round(100 * $plVoterCount / $verifiedCount) : 0;
    $leadLabel = '-';
    if ($plWin) { $names = []; foreach ($plOpts as $o) if (in_array((int)$o['id'], $plWin, true)) $names[] = $o['label']; $leadLabel = implode(' & ', $names); }
  ?>
    <p><a href="admin.php?view=polls" style="text-decoration:underline">&larr; All polls</a></p>

    <div class="ad-card has-head">
      <div class="ad-head">
        <div>
          <h6><?= e($pl['question']) ?></h6>
          <small><?= pollBadges($pl) ?></small>
          <?php if ($pl['description']): ?><small><?= nl2br(e($pl['description'])) ?></small><?php endif; ?>
          <small>Created <?= e($pl['created_at']) ?><?= $pl['closes_at'] ? ' &middot; closes ' . e($pl['closes_at']) : ' &middot; no closing time' ?><?= $pl['allow_change'] ? ' &middot; members can change votes' : '' ?></small>
        </div>
        <div class="ad-actions">
          <?php if (!$plAnnounced): ?>
            <?php if ($plState === 'open'): plAction($pid, 'lock_poll', 'Lock voting', 'warning', 'Lock voting now? Nobody will be able to vote or change a vote.');
                  else: plAction($pid, 'unlock_poll', 'Reopen voting', 'success', 'Reopen voting for this poll?'); endif; ?>
            <?php plAction($pid, 'reset_poll_votes', 'Clear votes', 'ghost', 'Delete every vote in this poll? This cannot be undone.'); ?>
          <?php else: ?>
            <?php plAction($pid, 'revoke_poll', 'Revoke result', 'warning', 'Revoke the announced result? Members will no longer see the final numbers.'); ?>
          <?php endif; ?>
          <a class="ad-btn ghost sm" href="admin.php?export=poll&amp;poll=<?= $pid ?>"><?= icon('download', 14) ?> Export CSV</a>
          <a class="ad-btn ghost sm" href="polls.php?id=<?= $pid ?>" target="_blank" rel="noopener">Member view</a>
          <?php plAction($pid, 'delete_poll', 'Delete poll', 'danger', 'Delete this poll and all its votes? This cannot be undone.'); ?>
        </div>
      </div>
    </div>

    <div class="ad-stats">
      <?php
      statCard('users', 'Voters', (string)$plVoterCount, '<span>' . $turnout . '% of ' . (int)$verifiedCount . ' verified members</span>');
      statCard('check', 'Votes cast', (string)$totalVotes, '<span>' . ($pl['poll_type'] === 'multiple' ? 'members can pick several options' : 'one vote per member') . '</span>');
      statCard('star', $plAnnounced ? 'Winner' : 'Leading', $leadLabel, '<span>' . ($plWin ? (int)max(array_column($plOpts, 'votes')) . ' votes' : 'no votes yet') . '</span>');
      statCard('shield', 'Status', pollStateLabel($plState), '<span>' . ($pl['results_mode'] === 'live' ? 'members see live counts after voting' : 'members see counts only after you announce') . '</span>');
      ?>
    </div>

    <div class="ad-grid cols-2">
      <div class="ad-card has-head">
        <div class="ad-head"><div><h6>Results</h6><small>Percentages are out of <?= $plVoterCount ?> voter<?= $plVoterCount === 1 ? '' : 's' ?></small></div></div>
        <div class="ad-body pad">
          <?php $rows = []; $ci = 0;
          foreach ($plOpts as $o) { $v = (int)$o['votes']; $pc = $plVoterCount > 0 ? 100 * $v / $plVoterCount : 0;
              $rows[] = [$o['label'], $v . ($v === 1 ? ' vote' : ' votes') . ' · ' . round($pc) . '%', $pc, in_array((int)$o['id'], $plWin, true) ? 2 : 1]; }
          echo hbars($rows); ?>
        </div>
      </div>

      <div>
        <?php if (!$plAnnounced): ?>
        <div class="ad-card has-head">
          <div class="ad-head"><div><h6>Announce result</h6><small>Locks voting and shows the final numbers to every member</small></div></div>
          <form class="ad-pad ad-form" method="POST" onsubmit="return confirm('Announce the result? Voting will be locked.');">
            <?= csrfField() ?><input type="hidden" name="poll_id" value="<?= $pid ?>">
            <div class="ad-field full"><label for="prn">Message with the result (optional)</label><textarea class="ad-input" id="prn" name="result_note" rows="2" maxlength="500"></textarea></div>
            <div class="full"><label style="display:inline-flex;align-items:center;gap:.5rem;min-height:40px"><input type="checkbox" name="notify_members" value="1"> Notify all members</label></div>
            <div class="full"><button class="ad-btn primary" name="announce_poll" value="1" type="submit"><?= icon('star', 16) ?> Announce &amp; lock</button></div>
          </form>
        </div>
        <div class="ad-card has-head">
          <div class="ad-head"><div><h6>Closing time</h6><small>Voting locks by itself at this time. Leave empty for none.</small></div></div>
          <form class="ad-pad ad-form" method="POST">
            <?= csrfField() ?><input type="hidden" name="poll_id" value="<?= $pid ?>">
            <div class="ad-field"><label for="pcl">Closes at</label><input class="ad-input" id="pcl" type="datetime-local" name="closes_at" value="<?= $pl['closes_at'] ? e(date('Y-m-d\TH:i', strtotime($pl['closes_at']))) : '' ?>"></div>
            <div class="full"><button class="ad-btn ghost" name="set_poll_close" value="1" type="submit">Save closing time</button></div>
          </form>
        </div>
        <?php else: ?>
        <div class="ad-card has-head">
          <div class="ad-head"><div><h6>Announced</h6><small><?= e($pl['result_announced_at']) ?></small></div></div>
          <div class="ad-body pad"><?= $pl['result_note'] ? nl2br(e($pl['result_note'])) : '<span class="muted">No message was added.</span>' ?></div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Who voted (<?= $plVoterCount ?>)</h6><small><?= $pl['is_anonymous'] ? 'This poll is anonymous, so voter names are not stored in this view.' : 'Latest votes first' ?></small></div><?php if (!$pl['is_anonymous']) searchBox('#tbl-voters'); ?></div>
      <div class="ad-body ad-table-wrap">
        <?php if ($pl['is_anonymous']): ?><div class="ad-empty">Anonymous poll: only the totals above are shown.</div>
        <?php elseif (!$plVoters): ?><div class="ad-empty">Nobody has voted yet.</div>
        <?php else: ?>
        <table class="ad-table" id="tbl-voters"><thead><tr><th>Member</th><th>Voted for</th><th>When</th></tr></thead><tbody>
        <?php foreach ($plVoters as $v): ?>
          <tr><td><?php whoCell($v); ?></td><td><?= e($v['choices']) ?></td><td class="muted small num"><?= e($v['voted_at']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
      </div>
    </div>

  <?php else: ?>
    <?php if (isset($_GET['poll'])): ?><div class="ad-alert warn"><?= icon('alert', 20) ?><div>That poll no longer exists.</div></div><?php endif; ?>

    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Create a poll</h6><small>Ask members anything. They vote from the Polls page.</small></div></div>
      <form class="ad-pad ad-form" method="POST" id="plForm">
        <?= csrfField() ?><input type="hidden" name="create_poll" value="1">
        <div class="ad-field full"><label for="plq">Question</label><input class="ad-input" id="plq" type="text" name="question" maxlength="255" placeholder="Which game should we host next?" required></div>
        <div class="ad-field full"><label for="pld">Description (optional)</label><textarea class="ad-input" id="pld" name="description" rows="2" maxlength="1000"></textarea></div>

        <div class="full">
          <label style="display:block;margin-bottom:.4rem;font-size:.8125rem;font-weight:500">Options <span class="muted small">(2 to 10)</span></label>
          <div id="plOpts" style="display:grid;gap:.5rem">
            <input class="ad-input" type="text" name="options[]" maxlength="200" placeholder="Option 1" required>
            <input class="ad-input" type="text" name="options[]" maxlength="200" placeholder="Option 2" required>
          </div>
          <button class="ad-btn ghost sm" type="button" id="plAdd" style="margin-top:.5rem"><?= icon('plus', 14) ?> Add option</button>
        </div>

        <div class="ad-field"><label for="plt">Vote type</label>
          <select class="ad-input" id="plt" name="poll_type"><option value="single">Single choice</option><option value="multiple">Multiple choice</option></select></div>
        <div class="ad-field" id="plmBox" hidden><label for="plm">Max choices per member</label><input class="ad-input" id="plm" type="number" name="max_choices" min="2" max="10" value="2"></div>
        <div class="ad-field"><label for="plr">Results for members</label>
          <select class="ad-input" id="plr" name="results_mode"><option value="live">Live (visible after they vote)</option><option value="after_announce">Hidden until I announce</option></select></div>
        <div class="ad-field"><label for="plc">Closes at (optional)</label><input class="ad-input" id="plc" type="datetime-local" name="closes_at"></div>

        <div class="full" style="display:flex;gap:1.25rem;flex-wrap:wrap">
          <label style="display:inline-flex;align-items:center;gap:.5rem;min-height:40px"><input type="checkbox" name="is_anonymous" value="1"> Anonymous voting (I only see totals)</label>
          <label style="display:inline-flex;align-items:center;gap:.5rem;min-height:40px"><input type="checkbox" name="allow_change" value="1"> Let members change their vote</label>
          <label style="display:inline-flex;align-items:center;gap:.5rem;min-height:40px"><input type="checkbox" name="notify_members" value="1"> Notify all members</label>
        </div>
        <div class="full"><button class="ad-btn primary" type="submit"><?= icon('plus', 16) ?> Create poll</button></div>
      </form>
    </div>

    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>All polls (<?= count($polls) ?>)</h6><small><?= count(array_filter($polls, fn($p) => pollState($p) === 'open')) ?> open now</small></div><?php searchBox('#tbl-polls'); ?></div>
      <div class="ad-body ad-table-wrap">
        <?php if (!$polls): ?><div class="ad-empty">No polls yet. Create your first one above.</div><?php else: ?>
        <table class="ad-table" id="tbl-polls"><thead><tr><th>Poll</th><th>Status</th><th>Voters</th><th>Closes</th><th></th></tr></thead><tbody>
        <?php foreach ($polls as $p): $pt = $verifiedCount > 0 ? (int)round(100 * (int)$p['voters'] / $verifiedCount) : 0; ?>
          <tr>
            <td><b><?= e($p['question']) ?></b><br><span class="muted small">#<?= (int)$p['id'] ?> &middot; created <?= e($p['created_at']) ?></span></td>
            <td><?= pollBadges($p) ?></td>
            <td><div class="ad-meter" role="img" aria-label="<?= $pt ?>% turnout"><i style="width:<?= min(100, $pt) ?>%"></i></div><span class="muted small num"><?= (int)$p['voters'] ?> &middot; <?= $pt ?>%</span></td>
            <td class="muted small num"><?= $p['closes_at'] ? e($p['closes_at']) : '-' ?></td>
            <td><div class="ad-actions">
              <a class="ad-btn info sm" href="admin.php?view=polls&amp;poll=<?= (int)$p['id'] ?>">Manage</a>
              <?php plAction((int)$p['id'], 'delete_poll', 'Delete', 'danger', 'Delete this poll and all its votes?'); ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
      </div>
    </div>

    <script>
    (function () {
      var box = document.getElementById('plOpts'), add = document.getElementById('plAdd');
      var type = document.getElementById('plt'), mBox = document.getElementById('plmBox');
      if (!box) return;
      add.addEventListener('click', function () {
        var n = box.querySelectorAll('input').length;
        if (n >= 10) { add.disabled = true; return; }
        var i = document.createElement('input');
        i.className = 'ad-input'; i.type = 'text'; i.name = 'options[]'; i.maxLength = 200; i.placeholder = 'Option ' + (n + 1);
        box.appendChild(i); i.focus();
        if (n + 1 >= 10) add.disabled = true;
      });
      type.addEventListener('change', function () { mBox.hidden = type.value !== 'multiple'; });
    })();
    </script>
  <?php endif; ?>
<?php elseif ($view === 'clips'): ?>
  <?php if ($clips === null): ?>
    <div class="ad-alert warn"><?= icon('alert', 20) ?><div>The clips table does not exist yet. Run <code>migration_clips.sql</code> on your database, then reload.</div></div>
  <?php else: ?>
  <div class="ad-grid cols-2" style="grid-template-columns:1fr 1fr">
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Add a clip</h6><small>YouTube links play inside the site</small></div></div>
      <form class="ad-pad ad-form" method="POST">
        <?= csrfField() ?><input type="hidden" name="create_clip" value="1">
        <div class="ad-field"><label for="ct">Title</label><input class="ad-input" id="ct" type="text" name="title" maxlength="255" required></div>
        <div class="ad-field"><label for="cg">Game</label><input class="ad-input" id="cg" type="text" name="game" list="games" maxlength="100" required>
          <datalist id="games"><?php foreach (GAMES as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist></div>
        <div class="ad-field"><label for="cu">Clip link</label><input class="ad-input" id="cu" type="url" name="url" placeholder="https://youtu.be/..." required></div>
        <div class="ad-field"><label for="cb">Clip by (optional)</label><input class="ad-input" id="cb" type="text" name="submitted_by" maxlength="100"></div>
        <div class="full"><label style="display:inline-flex;align-items:center;gap:.5rem;min-height:40px"><input type="checkbox" name="is_featured" value="1"> Feature on the home page</label></div>
        <div class="full"><button class="ad-btn primary" type="submit"><?= icon('plus', 16) ?> Add clip</button></div>
      </form>
    </div>
    <div class="ad-card has-head">
      <div class="ad-head"><div><h6>Clips by game</h6><small><?= count($clips) ?> clips · <?= count(array_filter($clips, fn($c) => $c['is_featured'])) ?> featured</small></div></div>
      <div class="ad-body pad">
        <?php $mx = $clipsByGame ? max($clipsByGame) : 1; $rows = []; $ci = 0;
        foreach (array_slice($clipsByGame, 0, 6, true) as $g => $cnt) $rows[] = [$g, $cnt . ($cnt === 1 ? ' clip' : ' clips'), 100 * $cnt / $mx, ($ci++ % 5) + 1];
        echo hbars($rows); ?>
      </div>
    </div>
  </div>

  <div class="ad-card has-head">
    <div class="ad-head"><div><h6>All clips (<?= count($clips) ?>)</h6></div><?php searchBox('#tbl-clips'); ?></div>
    <div class="ad-body ad-table-wrap">
      <?php if (!$clips): ?><div class="ad-empty">No clips yet. Add your first one above.</div><?php else: ?>
      <table class="ad-table" id="tbl-clips"><thead><tr><th>Clip</th><th>Game</th><th>By</th><th>Featured</th><th>Added</th><th></th></tr></thead><tbody>
      <?php foreach ($clips as $c): $th = clipThumb($c['url']); ?>
        <tr>
          <td><div class="who"><?php if ($th): ?><img class="ad-thumb" src="<?= e($th) ?>" alt="" loading="lazy"><?php else: ?><span class="ad-thumb" aria-hidden="true"></span><?php endif; ?>
            <div><b><?= e($c['title']) ?></b><a class="muted small" href="<?= e($c['url']) ?>" target="_blank" rel="noopener noreferrer" style="text-decoration:underline">Open link</a></div></div></td>
          <td><span class="ad-badge info"><?= e($c['game']) ?></span></td>
          <td><?= e($c['submitted_by'] ?: '-') ?></td>
          <td><form method="POST"><?= csrfField() ?><input type="hidden" name="clip_id" value="<?= (int)$c['id'] ?>">
              <button class="ad-btn sm <?= $c['is_featured'] ? 'warning' : 'ghost' ?>" name="toggle_clip" value="1"><?= icon('star', 14) ?> <?= $c['is_featured'] ? 'Featured' : 'Feature' ?></button></form></td>
          <td class="muted small num"><?= e($c['created_at']) ?></td>
          <td><form method="POST" onsubmit="return confirm('Delete this clip?');"><?= csrfField() ?><input type="hidden" name="clip_id" value="<?= (int)$c['id'] ?>">
              <button class="ad-btn danger sm" name="delete_clip" value="1"><?= icon('trash', 14) ?> Delete</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
<?php endif; ?>

<script>
(function () {
  var boxes = document.querySelectorAll('[data-filter]');
  boxes.forEach(function (box) {
    box.addEventListener('input', function () {
      var q = box.value.trim().toLowerCase();
      document.querySelectorAll(box.dataset.filter + ' tbody tr').forEach(function (tr) {
        tr.hidden = q !== '' && tr.textContent.toLowerCase().indexOf(q) === -1;
      });
    });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== '/' || !boxes.length) return;
    var t = e.target.tagName;
    if (t === 'INPUT' || t === 'TEXTAREA' || t === 'SELECT') return;
    e.preventDefault(); boxes[0].focus();
  });
})();
</script>

<?php require 'includes/admin_bottom.php'; ?>