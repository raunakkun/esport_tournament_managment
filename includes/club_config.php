<?php
// ---------------------------------------------------------------
// Club settings - edit these, nothing else needs touching.
// ---------------------------------------------------------------
//const CLUB_NAME      = 'JMI Gaming Club';
const CLUB_TAGLINE   = 'Squad up. Play loud. Win together.';
const DISCORD_INVITE = 'https://discord.gg/your-invite-code';

// key => [label, url, description, brand colour]
const SOCIALS = [
    'youtube'   => ['YouTube',   'https://youtube.com/@yourclub',  'Full matches, highlights and tournament VODs', '#ff5a5a'],
    'instagram' => ['Instagram', 'https://instagram.com/yourclub', 'Reels, event photos and behind the scenes',    '#f472b6'],
    'twitch'    => ['Twitch',    'https://twitch.tv/yourclub',     'Live scrims and community game nights',         '#a970ff'],
    'x'         => ['X',         'https://x.com/yourclub',         'Announcements, brackets and quick updates',     '#e2e8f0'],
];
const GAMES = ['Valorant', 'BGMI', 'CS2', 'Free Fire', 'FIFA', 'Minecraft'];

// ---------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function clean($s): string { return trim(strip_tags((string)$s)); } // store raw, escape on output with e()

function youtubeId(string $url): ?string {
    return preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/))([A-Za-z0-9_-]{11})~', $url, $m) ? $m[1] : null;
}
function clipThumb(string $url): ?string {
    $id = youtubeId($url);
    return $id ? "https://i.ytimg.com/vi/$id/hqdefault.jpg" : null;
}
// Returns null if the clips table doesn't exist yet (migration not run).
function fetchClips(PDO $pdo, int $limit = 60, bool $featuredOnly = false): ?array {
    try {
        $sql = 'SELECT * FROM clips ' . ($featuredOnly ? 'WHERE is_featured = 1 ' : '') . 'ORDER BY created_at DESC LIMIT ' . (int)$limit;
        return $pdo->query($sql)->fetchAll();
    } catch (PDOException $ex) { return null; }
}
function countOf(PDO $pdo, string $sql): int {
    try { return (int)$pdo->query($sql)->fetchColumn(); } catch (PDOException $ex) { return 0; }
}
function money($v): string {
    return (float)$v == 0 ? 'Free' : rtrim(rtrim(number_format((float)$v, 2), '0'), '.');
}
