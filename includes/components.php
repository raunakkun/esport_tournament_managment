<?php
// Reusable UI fragments shared by several pages.

function eventCard(array $ev, int $i = 0): string {
    $total = max(1, (int)$ev['total_seats']);
    $pct   = (int)round(100 * ($total - (int)$ev['available_seats']) / $total);
    $ts    = strtotime($ev['event_date']);
    $sold  = (int)$ev['available_seats'] <= 0;
    ob_start(); ?>
    <article class="card card-lift reveal" style="--i:<?= $i ?>;--h:<?= ((int)$ev['id'] * 47) % 360 ?>">
        <div class="event-banner">
            <div class="date-chip"><b><?= date('d', $ts) ?></b><span><?= date('M', $ts) ?></span></div>
            <?= $sold ? '<span class="badge badge-bad">Sold out</span>' : '<span class="badge badge-ok">' . (int)$ev['available_seats'] . ' seats left</span>' ?>
        </div>
        <h3><?= e($ev['title']) ?></h3>
        <ul class="meta-list">
            <li><?= icon('clock', 16) ?> <?= date('D, g:i A', $ts) ?></li>
            <li><?= icon('pin', 16) ?> <?= e($ev['venue']) ?></li>
        </ul>
        <div class="meter" role="img" aria-label="<?= $pct ?>% of seats booked"><i style="width:<?= $pct ?>%"></i></div>
        <div class="event-foot">
            <span class="price"><?= (float)$ev['price'] > 0 ? icon('rupee', 18) : '' ?><?= money($ev['price']) ?></span>
            <a class="btn btn-primary btn-sm" href="event_details.php?id=<?= (int)$ev['id'] ?>">View event <?= icon('arrow', 16) ?></a>
        </div>
    </article>
    <?php return ob_get_clean();
}

function clipCard(array $c, int $i = 0): string {
    $yt = youtubeId($c['url']);
    $thumb = clipThumb($c['url']);
    $label = 'Play clip: ' . $c['title'];
    ob_start(); ?>
    <article class="card card-lift clip reveal" style="--i:<?= $i ?>" data-game="<?= e($c['game']) ?>">
        <?php if ($yt): ?>
        <button class="clip-thumb" type="button" data-yt="<?= e($yt) ?>" data-title="<?= e($c['title']) ?>" aria-label="<?= e($label) ?>">
        <?php else: ?>
        <a class="clip-thumb" href="<?= e($c['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($label) ?> (opens in a new tab)">
        <?php endif; ?>
            <?php if ($thumb): ?><img src="<?= e($thumb) ?>" alt="" loading="lazy" width="480" height="360"><?php endif; ?>
            <span class="clip-play"><span><?= icon('play', 26) ?></span></span>
        <?= $yt ? '</button>' : '</a>' ?>
        <div class="clip-body">
            <span class="tag"><?= e($c['game']) ?></span>
            <h3><?= e($c['title']) ?></h3>
            <p class="muted small"><?= !empty($c['submitted_by']) ? 'Clip by ' . e($c['submitted_by']) : 'Club highlight' ?></p>
        </div>
    </article>
    <?php return ob_get_clean();
}

function socialCard(string $key, int $i = 0): string {
    [$label, $url, $desc, $colour] = SOCIALS[$key];
    ob_start(); ?>
    <a class="card card-lift social reveal" style="--i:<?= $i ?>;--brand:<?= e($colour) ?>" href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer">
        <span class="ico"><?= icon($key, 28) ?></span>
        <span><b><?= e($label) ?></b><span><?= e($desc) ?></span></span>
    </a>
    <?php return ob_get_clean();
}

function payBadge(string $status): string {
    if ($status === 'success') return '<span class="badge badge-ok">' . icon('check', 14) . ' Paid</span>';
    if ($status === 'failed')  return '<span class="badge badge-bad">Failed</span>';
    return '<span class="badge badge-warn">Pending</span>';
}
