<?php
/** Admin-controlled release of QR tickets, per event (events.tickets_released_at). */

/** False until migration_ticket_release.sql has been run. */
function ticketsReady(PDO $pdo): bool {
    static $ok = null;
    if ($ok === null) {
        try { $ok = (bool)$pdo->query("SHOW COLUMNS FROM events LIKE 'tickets_released_at'")->fetch(); }
        catch (PDOException $e) { $ok = false; }
    }
    return $ok;
}

function ticketsReleased(array $ev): bool {
    return !empty($ev['tickets_released_at']);
}

/** [event_id => true] for events whose tickets are released, or null if the migration is not run (treated as all open, so the site keeps working). */
function releasedEventIds(PDO $pdo): ?array {
    if (!ticketsReady($pdo)) return null;
    $ids = $pdo->query("SELECT id FROM events WHERE tickets_released_at IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    return array_flip($ids);
}

/** Can a normal user see the ticket/QR of this event right now? */
function ticketsOpenFor(PDO $pdo, int $eventId): bool {
    $r = releasedEventIds($pdo);
    return $r === null || isset($r[$eventId]);
}