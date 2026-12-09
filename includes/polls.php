<?php
// Polling helpers. Needs config.php (e(), clean()) to be loaded first.

function pollsReady(PDO $pdo): bool {
    try { $pdo->query("SELECT 1 FROM poll_votes LIMIT 1"); $pdo->query("SELECT 1 FROM poll_options LIMIT 1"); $pdo->query("SELECT 1 FROM polls LIMIT 1"); return true; }
    catch (PDOException $ex) { return false; }
}

/** announced | locked | closed (time ran out) | open */
function pollState(array $p): string {
    if (!empty($p['result_announced_at'])) return 'announced';
    if (!empty($p['is_locked'])) return 'locked';
    if (!empty($p['closes_at']) && strtotime($p['closes_at']) <= time()) return 'closed';
    return 'open';
}
function pollOpen(array $p): bool { return pollState($p) === 'open'; }

function pollFetch(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare("SELECT * FROM polls WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** All polls, newest first, with the number of distinct voters. */
function pollFetchAll(PDO $pdo): array {
    return $pdo->query("
        SELECT p.*, (SELECT COUNT(DISTINCT v.user_id) FROM poll_votes v WHERE v.poll_id = p.id) AS voters
        FROM polls p ORDER BY p.id DESC
    ")->fetchAll();
}

/** Options with their vote counts. */
function pollOptions(PDO $pdo, int $pollId): array {
    $st = $pdo->prepare("
        SELECT o.id, o.label, o.sort_order, COUNT(v.id) AS votes
        FROM poll_options o LEFT JOIN poll_votes v ON v.option_id = o.id
        WHERE o.poll_id = ?
        GROUP BY o.id, o.label, o.sort_order
        ORDER BY o.sort_order ASC, o.id ASC
    ");
    $st->execute([$pollId]);
    return $st->fetchAll();
}

function pollVoterCount(PDO $pdo, int $pollId): int {
    $st = $pdo->prepare("SELECT COUNT(DISTINCT user_id) FROM poll_votes WHERE poll_id = ?");
    $st->execute([$pollId]);
    return (int)$st->fetchColumn();
}

function pollUserVotes(PDO $pdo, int $pollId, int $userId): array {
    $st = $pdo->prepare("SELECT option_id FROM poll_votes WHERE poll_id = ? AND user_id = ?");
    $st->execute([$pollId, $userId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Ids of the option(s) with the most votes (empty when nobody voted). */
function pollWinnerIds(array $options): array {
    $max = 0;
    foreach ($options as $o) $max = max($max, (int)$o['votes']);
    if ($max <= 0) return [];
    $ids = [];
    foreach ($options as $o) if ((int)$o['votes'] === $max) $ids[] = (int)$o['id'];
    return $ids;
}

/** Open polls this member has not voted in yet (for the dashboard). */
function pollOpenForUser(PDO $pdo, int $userId, int $limit = 3): array {
    $st = $pdo->prepare("
        SELECT p.* FROM polls p
        WHERE p.is_locked = 0 AND p.result_announced_at IS NULL
          AND NOT EXISTS (SELECT 1 FROM poll_votes v WHERE v.poll_id = p.id AND v.user_id = ?)
        ORDER BY p.id DESC
    ");
    $st->execute([$userId]);
    $out = [];
    foreach ($st->fetchAll() as $p) { if (pollOpen($p)) $out[] = $p; if (count($out) >= $limit) break; }
    return $out;
}

/** May a member see the numbers right now? */
function pollResultsVisible(array $p, bool $hasVoted): bool {
    if (!empty($p['result_announced_at'])) return true;
    if ($p['results_mode'] !== 'live') return false;
    return $hasVoted || !pollOpen($p);
}

/**
 * Create a poll with its options.
 * $d: question, description, options[], poll_type, max_choices, results_mode, is_anonymous, allow_change, closes_at
 * Returns ['ok'=>bool, 'msg'=>string, 'id'=>int].
 */
function pollCreate(PDO $pdo, array $d, int $adminId): array {
    $fail = fn(string $m) => ['ok' => false, 'msg' => $m, 'id' => 0];

    $question = mb_substr(clean($d['question'] ?? ''), 0, 255);
    $desc     = mb_substr(clean($d['description'] ?? ''), 0, 1000);
    if ($question === '') return $fail('Write the question for the poll.');

    $opts = []; $seen = [];
    foreach ((array)($d['options'] ?? []) as $raw) {
        $lab = mb_substr(clean((string)$raw), 0, 200);
        if ($lab === '') continue;
        $key = mb_strtolower($lab);
        if (isset($seen[$key])) return $fail('Two options are the same: "' . $lab . '".');
        $seen[$key] = true; $opts[] = $lab;
    }
    if (count($opts) < 2)  return $fail('Add at least 2 options.');
    if (count($opts) > 10) return $fail('A poll can have at most 10 options.');

    $type = ($d['poll_type'] ?? 'single') === 'multiple' ? 'multiple' : 'single';
    $max = 1;
    if ($type === 'multiple') {
        $max = (int)($d['max_choices'] ?? 0);
        if ($max < 2 || $max > count($opts)) $max = count($opts);
    }
    $mode = ($d['results_mode'] ?? 'live') === 'after_announce' ? 'after_announce' : 'live';

    $closes = null;
    $rawClose = trim((string)($d['closes_at'] ?? ''));
    if ($rawClose !== '') {
        $ts = strtotime($rawClose);
        if (!$ts) return $fail('The closing time is not a valid date.');
        if ($ts <= time()) return $fail('The closing time must be in the future.');
        $closes = date('Y-m-d H:i:s', $ts);
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO polls (question, description, poll_type, max_choices, results_mode, is_anonymous, allow_change, closes_at, created_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$question, $desc !== '' ? $desc : null, $type, $max, $mode,
                       !empty($d['is_anonymous']) ? 1 : 0, !empty($d['allow_change']) ? 1 : 0, $closes, $adminId ?: null]);
        $id = (int)$pdo->lastInsertId();
        $ins = $pdo->prepare("INSERT INTO poll_options (poll_id, label, sort_order) VALUES (?, ?, ?)");
        foreach ($opts as $i => $lab) $ins->execute([$id, $lab, $i]);
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return $fail('Could not create the poll. Please try again.');
    }
    return ['ok' => true, 'msg' => 'Poll created.', 'id' => $id];
}

/**
 * Save a member's vote. Locks the poll row so a lock/announce by the admin
 * can never slip in between the check and the insert.
 * Returns [bool ok, string message].
 */
function pollCast(PDO $pdo, int $pollId, int $userId, array $optionIds): array {
    $optionIds = array_values(array_unique(array_filter(array_map('intval', $optionIds), fn($v) => $v > 0)));
    if (!$optionIds) return [false, 'Pick an option first.'];

    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM polls WHERE id = ? FOR UPDATE");
        $st->execute([$pollId]);
        $p = $st->fetch();
        if (!$p) { $pdo->rollBack(); return [false, 'Poll not found.']; }
        if (!pollOpen($p)) { $pdo->rollBack(); return [false, 'Voting is closed for this poll.']; }

        $max = $p['poll_type'] === 'multiple' ? (int)$p['max_choices'] : 1;
        if (count($optionIds) > $max) {
            $pdo->rollBack();
            return [false, $max === 1 ? 'Pick only one option.' : "You can pick up to $max options."];
        }

        $in = implode(',', array_fill(0, count($optionIds), '?'));
        $chk = $pdo->prepare("SELECT COUNT(*) FROM poll_options WHERE poll_id = ? AND id IN ($in)");
        $chk->execute(array_merge([$pollId], $optionIds));
        if ((int)$chk->fetchColumn() !== count($optionIds)) { $pdo->rollBack(); return [false, 'That option does not belong to this poll.']; }

        $has = $pdo->prepare("SELECT COUNT(*) FROM poll_votes WHERE poll_id = ? AND user_id = ?");
        $has->execute([$pollId, $userId]);
        $already = (int)$has->fetchColumn() > 0;
        if ($already && !$p['allow_change']) { $pdo->rollBack(); return [false, 'You have already voted in this poll.']; }

        if ($already) $pdo->prepare("DELETE FROM poll_votes WHERE poll_id = ? AND user_id = ?")->execute([$pollId, $userId]);
        $ins = $pdo->prepare("INSERT INTO poll_votes (poll_id, option_id, user_id) VALUES (?, ?, ?)");
        foreach ($optionIds as $oid) $ins->execute([$pollId, $oid, $userId]);
        $pdo->commit();
        return [true, $already ? 'Your vote was updated.' : 'Thanks, your vote is in!'];
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Could not save your vote. Please try again.'];
    }
}

/** Short label for a state, used by both the member page and the admin panel. */
function pollStateLabel(string $state): string {
    return ['open' => 'Open', 'locked' => 'Voting locked', 'closed' => 'Closed', 'announced' => 'Result announced'][$state] ?? $state;
}

/** Member-facing styles (neutral colours so they fit light or dark themes). */
function pollsCss(): void {
    static $done = false; if ($done) return; $done = true; ?>
<style>
.pl-grid{display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(300px,1fr))}
.pl-card{display:flex;flex-direction:column;gap:.6rem;padding:1.1rem 1.2rem;border-radius:14px;border:1px solid rgba(128,128,160,.3);background:rgba(128,128,160,.07);color:inherit;text-decoration:none;transition:transform .15s,border-color .15s}
.pl-card:hover{transform:translateY(-2px);border-color:rgba(128,128,160,.6)}
.pl-card h3{margin:0;font-size:1.05rem;line-height:1.3}
.pl-meta{display:flex;gap:.4rem;flex-wrap:wrap;align-items:center;font-size:.8rem;opacity:.85}
.pl-badge{display:inline-flex;align-items:center;padding:.15rem .55rem;border-radius:999px;font-size:.72rem;font-weight:600;border:1px solid rgba(128,128,160,.45)}
.pl-badge.open{color:#22c55e;border-color:rgba(34,197,94,.5);background:rgba(34,197,94,.1)}
.pl-badge.locked,.pl-badge.closed{color:#f59e0b;border-color:rgba(245,158,11,.5);background:rgba(245,158,11,.1)}
.pl-badge.announced{color:#60a5fa;border-color:rgba(96,165,250,.5);background:rgba(96,165,250,.1)}
.pl-badge.voted{color:#a78bfa;border-color:rgba(167,139,250,.5);background:rgba(167,139,250,.1)}
.pl-box{padding:1.25rem;border-radius:14px;border:1px solid rgba(128,128,160,.3);background:rgba(128,128,160,.07);margin-bottom:1.25rem}
.pl-opt{display:flex;align-items:center;gap:.7rem;padding:.7rem .9rem;margin-bottom:.5rem;border-radius:10px;border:1px solid rgba(128,128,160,.35);cursor:pointer;transition:border-color .15s,background .15s}
.pl-opt:hover{border-color:rgba(128,128,160,.7)}
.pl-opt:has(input:checked){border-color:#7c5cff;background:rgba(124,92,255,.12)}
.pl-opt input{width:18px;height:18px;accent-color:#7c5cff;flex:none}
.pl-res{display:grid;gap:.85rem;margin:0;padding:0;list-style:none}
.pl-res .row{display:flex;justify-content:space-between;gap:1rem;font-size:.92rem;margin-bottom:.3rem}
.pl-res .row b{font-weight:600}
.pl-bar{height:10px;border-radius:99px;background:rgba(128,128,160,.25);overflow:hidden}
.pl-bar i{display:block;height:100%;border-radius:inherit;background:#7c5cff;transition:width .6s}
.pl-res li.win .pl-bar i{background:#22c55e}
.pl-res li.mine .row span:first-child::after{content:" \2713 your vote";font-size:.75rem;opacity:.75}
.pl-note{margin:.5rem 0 0;font-size:.85rem;opacity:.8}
</style>
<?php }

/** Member-facing result bars. */
function pollResultsHtml(array $options, int $voters, array $mine, array $winners, bool $highlightWinners): string {
    $h = '<ul class="pl-res">';
    foreach ($options as $o) {
        $v = (int)$o['votes'];
        $pct = $voters > 0 ? (int)round(100 * $v / $voters) : 0;
        $cls = (in_array((int)$o['id'], $mine, true) ? 'mine ' : '') . ($highlightWinners && in_array((int)$o['id'], $winners, true) ? 'win' : '');
        $h .= '<li class="' . $cls . '"><div class="row"><span>' . e($o['label']) . '</span><b>' . $v . ' &middot; ' . $pct . '%</b></div>'
            . '<div class="pl-bar"><i style="width:' . max($v > 0 ? 2 : 0, $pct) . '%"></i></div></li>';
    }
    return $h . '</ul>';
}