<?php
// Expects: $view, $pendingCount, $message, $flashType
$titles = ['dashboard' => 'Dashboard', 'events' => 'Events', 'monitor' => 'Event monitor', 'tickets' => 'QR tickets', 'users' => 'Members', 'payments' => 'Payments', 'clips' => 'Clips', 'notifications' => 'Notifications','polls' => 'Polls'];
$navIcons = ['dashboard' => 'dashboard', 'events' => 'calendar', 'monitor' => 'star', 'tickets' => 'check', 'users' => 'users', 'payments' => 'card', 'clips' => 'film', 'notifications' => 'alert', 'polls' => 'shield'];
$adminName = $_SESSION['full_name'] ?? 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titles[$view]) ?> | Admin | <?= e(CLUB_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&family=Roboto+Slab:wght@700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="admin">
  <style>
    /* =========================================================
   ADMIN PANEL - shadcn/ui "zinc dark" in plain CSS
   Flat surfaces, 1px borders, ring focus, tiny radii, no glow.
   Drop-in: every class name from the old file still works.
   Add to <head> (optional, falls back to system fonts):
   <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
   ========================================================= */
:root{
  color-scheme:dark;
  /* shadcn tokens (zinc, dark) */
  --background:240 10% 3.9%;
  --foreground:0 0% 98%;
  --card:240 10% 5.5%;
  --muted:240 3.7% 15.9%;
  --muted-foreground:240 5% 64.9%;
  --border:240 3.7% 15.9%;
  --input:240 3.7% 18%;
  --ring:240 4.9% 83.9%;
  --primary:0 0% 98%;
  --primary-foreground:240 5.9% 10%;
  --secondary:240 3.7% 15.9%;
  --destructive:0 72% 55%;
  --success:152 60% 45%;
  --warning:38 92% 55%;
  --info:217 91% 64%;
  --chart-1:217 91% 64%;
  --chart-2:152 60% 45%;
  --chart-3:38 92% 55%;
  --chart-4:280 75% 68%;
  --chart-5:0 72% 62%;
  --radius:.5rem;

  --ad-bg:hsl(var(--background));
  --ad-card:hsl(var(--card));
  --ad-line:hsl(var(--border));
  --ad-line-2:hsl(240 3.7% 22%);
  --ad-text:hsl(var(--foreground));
  --ad-muted:hsl(var(--muted-foreground));

  /* old gradient names kept (now flat) so any leftover inline style still works */
  --g-primary:hsl(var(--primary));--g-info:hsl(var(--info));--g-success:hsl(var(--success));
  --g-warning:hsl(var(--warning));--g-danger:hsl(var(--destructive));--g-dark:hsl(var(--muted));

  --font-ui:'Inter',ui-sans-serif,system-ui,-apple-system,'Segoe UI',sans-serif;
  --font-head:var(--font-ui);
  --font-mono:ui-monospace,'SF Mono',Menlo,Consolas,monospace;
  --ease:cubic-bezier(.4,0,.2,1);
}
*,*::before,*::after{box-sizing:border-box;border-color:var(--ad-line)}
[hidden]{display:none!important}
html{scroll-behavior:smooth}
body.admin{margin:0;background:var(--ad-bg);color:var(--ad-text);font:400 .875rem/1.55 var(--font-ui);-webkit-font-smoothing:antialiased;font-feature-settings:"cv11","ss01"}
:where(.admin) a{color:inherit;text-decoration:none}
.admin ::selection{background:hsl(var(--info)/.35)}
.admin :focus-visible{outline:2px solid hsl(var(--ring)/.8);outline-offset:2px;border-radius:6px}
.admin h1,.admin h2,.admin h3,.admin h4,.admin h5,.admin h6{margin:0;font-weight:600;letter-spacing:-.015em;line-height:1.2;color:var(--ad-text)}
.admin p{margin:0}
.admin .icon{flex:none;vertical-align:middle}
.admin code{font:500 .75rem var(--font-mono);padding:.15rem .4rem;border-radius:4px;background:hsl(var(--muted));border:1px solid var(--ad-line)}
.muted{color:var(--ad-muted)} .small{font-size:.75rem}
.num{font-variant-numeric:tabular-nums}
.admin *{scrollbar-width:thin;scrollbar-color:hsl(240 3.7% 24%) transparent}
.admin ::-webkit-scrollbar{width:8px;height:8px}
.admin ::-webkit-scrollbar-thumb{background:hsl(240 3.7% 24%);border-radius:99px}

/* ---------- Sidebar ---------- */
.ad-sidebar{position:fixed;z-index:60;top:0;bottom:0;left:0;width:248px;padding:.75rem;display:flex;flex-direction:column;
  background:var(--ad-card);border-right:1px solid var(--ad-line);overflow-y:auto;transition:transform .3s var(--ease)}
.ad-brand{display:flex;align-items:center;gap:.6rem;padding:.5rem .5rem .9rem;font-weight:600;font-size:.9375rem;letter-spacing:-.01em;color:var(--ad-text)}
.ad-brand .mark{display:grid;place-items:center;width:30px;height:30px;border-radius:8px;background:hsl(var(--primary));color:hsl(var(--primary-foreground))}
.ad-hr{height:1px;margin:0 0 .75rem;border:0;background:var(--ad-line)}
.ad-nav{display:grid;gap:2px;margin:0;padding:0;list-style:none}
.ad-nav-label{margin:1rem .6rem .35rem;font-size:.75rem;font-weight:500;color:var(--ad-muted)}
.ad-nav a{display:flex;align-items:center;gap:.65rem;min-height:40px;padding:.45rem .65rem;border-radius:6px;color:var(--ad-muted);font-size:.8125rem;font-weight:500;
  transition:background .15s var(--ease),color .15s var(--ease)}
.ad-nav a:hover{background:hsl(var(--muted)/.6);color:var(--ad-text)}
.ad-nav a[aria-current=page]{background:hsl(var(--muted));color:var(--ad-text)}
.ad-nav .count{margin-left:auto;min-width:20px;padding:.1rem .45rem;border-radius:999px;background:hsl(var(--destructive)/.15);color:hsl(0 90% 76%);font-size:.6875rem;font-weight:600;text-align:center}
.ad-side-foot{margin-top:auto;padding-top:1rem;display:grid;gap:.5rem}
.ad-main{margin-left:248px;padding:1rem 1.75rem 3rem;min-height:100vh}
@media(max-width:1100px){
  .ad-sidebar{transform:translateX(-100%)}
  .ad-sidebar.open{transform:none}
  .ad-main{margin-left:0;padding:1rem}
}
.ad-scrim{position:fixed;inset:0;z-index:55;background:rgba(0,0,0,.6);display:none}
.ad-scrim.open{display:block}

/* ---------- Top bar ---------- */
.ad-top{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.25rem 0 1.25rem;margin-bottom:1.25rem;border-bottom:1px solid var(--ad-line)}
.ad-crumbs{font-size:.75rem;color:var(--ad-muted)} .ad-crumbs b{color:var(--ad-text);font-weight:500}
.ad-top h1{font-size:1.5rem;margin-top:.15rem}
.ad-top-actions{display:flex;align-items:center;gap:.5rem}
.ad-burger{display:none;width:40px;height:40px;border:1px solid var(--ad-line-2);border-radius:var(--radius);background:transparent;color:var(--ad-text);cursor:pointer;place-items:center}
.ad-burger:hover{background:hsl(var(--muted))}
@media(max-width:1100px){.ad-burger{display:grid}}
.ad-chip{display:inline-flex;align-items:center;gap:.5rem;min-height:40px;padding:.3rem .8rem .3rem .35rem;border-radius:999px;border:1px solid var(--ad-line);font-weight:500;font-size:.8125rem;transition:background .15s var(--ease)}
.ad-chip:hover{background:hsl(var(--muted)/.6)}
.ad-avatar{display:grid;place-items:center;width:28px;height:28px;flex:none;border-radius:50%;background:hsl(var(--muted));border:1px solid var(--ad-line-2);color:var(--ad-text);font-weight:600;font-size:.75rem}

/* ---------- Cards ---------- */
.ad-card{position:relative;border-radius:calc(var(--radius) + 4px);border:1px solid var(--ad-line);background:var(--ad-card);margin-bottom:1.25rem}
.ad-card.has-head{overflow:hidden}
.ad-head{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap;padding:1.1rem 1.25rem .9rem;border-bottom:1px solid var(--ad-line);background:none;color:var(--ad-text)}
.ad-head h6{font-size:.9375rem;color:var(--ad-text)}
.ad-head small,.ad-desc{display:block;margin-top:.2rem;font-size:.8125rem;color:var(--ad-muted);font-weight:400}
.ad-head .tools{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap}
.ad-body{padding:0}
.ad-card>.ad-body.pad,.ad-pad{padding:1.1rem 1.25rem 1.25rem}
.ad-grid{display:grid;gap:1.25rem;margin-bottom:1.25rem}
.ad-grid>.ad-card{margin-bottom:0}
.ad-grid.cols-2{grid-template-columns:1.7fr 1fr}
.ad-grid.cols-3{grid-template-columns:repeat(3,1fr)}
.ad-grid.even{grid-template-columns:1fr 1fr}
@media(max-width:1100px){.ad-grid.cols-2,.ad-grid.cols-3,.ad-grid.even{grid-template-columns:1fr}}

/* ---------- Stat cards ---------- */
.ad-stats{display:grid;gap:1.25rem;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));margin-bottom:1.25rem}
.ad-stat{margin:0;padding:1.1rem 1.25rem}
.ad-stat .top{display:flex;align-items:center;justify-content:space-between;gap:.5rem;color:var(--ad-muted);font-size:.8125rem;font-weight:500}
.ad-stat .top .ico{color:var(--ad-muted)}
.ad-stat .val{margin-top:.5rem;font-size:1.75rem;font-weight:700;letter-spacing:-.03em;font-variant-numeric:tabular-nums}
.ad-stat .foot{margin-top:.35rem;display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;font-size:.75rem;color:var(--ad-muted)}
.ad-stat .foot b{color:var(--ad-text);font-weight:600}
.trend{display:inline-flex;align-items:center;gap:.2rem;padding:.1rem .45rem;border-radius:999px;font-size:.6875rem;font-weight:600;border:1px solid transparent}
.trend.up{color:hsl(152 65% 62%);background:hsl(var(--success)/.12);border-color:hsl(var(--success)/.25)}
.trend.down{color:hsl(0 90% 76%);background:hsl(var(--destructive)/.12);border-color:hsl(var(--destructive)/.25)}
.trend.flat{color:var(--ad-muted);background:hsl(var(--muted)/.6);border-color:var(--ad-line)}

/* ---------- Tabs / segmented ---------- */
.ad-tabs{display:inline-flex;gap:2px;padding:3px;border-radius:calc(var(--radius) + 1px);background:hsl(var(--muted)/.7)}
.ad-tabs a{display:inline-flex;align-items:center;min-height:32px;padding:.25rem .75rem;border-radius:var(--radius);font-size:.75rem;font-weight:500;color:var(--ad-muted);transition:color .15s var(--ease),background .15s var(--ease)}
.ad-tabs a:hover{color:var(--ad-text)}
.ad-tabs a[aria-current=true]{background:hsl(var(--background));color:var(--ad-text);box-shadow:0 0 0 1px var(--ad-line-2)}

/* ---------- Charts ---------- */
.ch{width:100%;height:auto;display:block;overflow:visible}
.ch .grid{stroke:var(--ad-line);stroke-width:1;stroke-dasharray:3 4}
.ch text{fill:var(--ad-muted);font:400 11px var(--font-ui)}
.ch .line{fill:none;stroke:hsl(var(--chart-1));stroke-width:2;stroke-linejoin:round;stroke-linecap:round}
.ch .area-stop-a{stop-color:hsl(var(--chart-1));stop-opacity:.35}
.ch .area-stop-b{stop-color:hsl(var(--chart-1));stop-opacity:0}
.ch .dot{fill:var(--ad-bg);stroke:hsl(var(--chart-1));stroke-width:2;opacity:0;transition:opacity .12s}
.ch .hit{fill:transparent}
.ch .pt:hover .dot{opacity:1}
.ch .pt:hover ~ .none{display:none}
.ch-empty{display:grid;place-items:center;min-height:200px;color:var(--ad-muted);font-size:.8125rem}
.donut-wrap{display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap}
.donut{width:150px;height:150px;flex:none}
.donut circle{fill:none;stroke-width:4.2}
.donut .track{stroke:hsl(var(--muted))}
.donut text{fill:var(--ad-text);font:700 7px var(--font-ui);text-anchor:middle}
.donut text.sub{fill:var(--ad-muted);font:400 2.6px var(--font-ui)}
.legend{display:grid;gap:.55rem;flex:1;min-width:140px;margin:0;padding:0;list-style:none}
.legend li{display:flex;align-items:center;gap:.5rem;font-size:.8125rem}
.legend li b{margin-left:auto;font-variant-numeric:tabular-nums}
.sw{width:10px;height:10px;border-radius:3px;flex:none}
.c1{--c:hsl(var(--chart-1))}.c2{--c:hsl(var(--chart-2))}.c3{--c:hsl(var(--chart-3))}.c4{--c:hsl(var(--chart-4))}.c5{--c:hsl(var(--chart-5))}
.sw,.donut .seg{background:var(--c);stroke:var(--c)}
.hbars{display:grid;gap:.9rem;margin:0;padding:0;list-style:none}
.hbars li{display:grid;gap:.35rem}
.hbars .row{display:flex;justify-content:space-between;gap:1rem;font-size:.8125rem}
.hbars .row span:first-child{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:500}
.hbars .row span:last-child{color:var(--ad-muted);font-variant-numeric:tabular-nums;white-space:nowrap}
.bar{height:8px;border-radius:99px;background:hsl(var(--muted));overflow:hidden}
.bar i{display:block;height:100%;border-radius:inherit;background:var(--c,hsl(var(--chart-1)));transition:width .6s var(--ease)}

/* ---------- Tables ---------- */
.ad-table-wrap{overflow-x:auto}
.ad-table{width:100%;min-width:640px;border-collapse:collapse}
.ad-table th{padding:.65rem 1.25rem;text-align:left;white-space:nowrap;font-size:.75rem;font-weight:500;color:var(--ad-muted);border-bottom:1px solid var(--ad-line);background:hsl(var(--muted)/.25)}
.ad-table td{padding:.8rem 1.25rem;border-bottom:1px solid var(--ad-line);font-size:.8125rem;vertical-align:middle}
.ad-table tr:last-child td{border-bottom:0}
.ad-table tbody tr{transition:background .12s var(--ease)}
.ad-table tbody tr:hover{background:hsl(var(--muted)/.35)}
.ad-table .who{display:flex;align-items:center;gap:.65rem}
.ad-table .who b{display:block;font-weight:500}
.ad-table .who span:not(.ad-avatar){font-size:.75rem;color:var(--ad-muted)}
.ad-thumb{width:80px;aspect-ratio:16/9;border-radius:6px;object-fit:cover;background:hsl(var(--muted));border:1px solid var(--ad-line);flex:none;display:block}
.ad-meter{width:110px;height:6px;border-radius:99px;background:hsl(var(--muted));overflow:hidden;margin-bottom:.3rem}
.ad-meter i{display:block;height:100%;border-radius:inherit;background:hsl(var(--primary))}
.ad-empty{padding:2.5rem 1rem;text-align:center;color:var(--ad-muted);font-size:.8125rem}
.ad-table-foot{padding:.65rem 1.25rem;border-top:1px solid var(--ad-line);font-size:.75rem;color:var(--ad-muted)}

/* ---------- Badges ---------- */
.ad-badge{display:inline-flex;align-items:center;padding:.2rem .55rem;border-radius:999px;font-size:.6875rem;font-weight:600;line-height:1.2;border:1px solid var(--ad-line-2);color:var(--ad-text)}
.ad-badge.primary{background:hsl(var(--muted));}
.ad-badge.info{color:hsl(217 95% 76%);background:hsl(var(--info)/.12);border-color:hsl(var(--info)/.28)}
.ad-badge.success{color:hsl(152 65% 62%);background:hsl(var(--success)/.12);border-color:hsl(var(--success)/.28)}
.ad-badge.warning{color:hsl(38 95% 68%);background:hsl(var(--warning)/.12);border-color:hsl(var(--warning)/.28)}
.ad-badge.danger{color:hsl(0 90% 76%);background:hsl(var(--destructive)/.12);border-color:hsl(var(--destructive)/.28)}

/* ---------- Forms / buttons ---------- */
.ad-form{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(240px,1fr))}
.ad-form .full{grid-column:1/-1}
.ad-field label{display:block;margin-bottom:.4rem;font-size:.8125rem;font-weight:500;color:var(--ad-text)}
.ad-input{width:100%;min-height:40px;padding:.5rem .75rem;border:1px solid hsl(var(--input));border-radius:var(--radius);background:transparent;color:var(--ad-text);font:inherit;font-size:.875rem;
  transition:border-color .15s var(--ease),box-shadow .15s var(--ease)}
.ad-input::placeholder{color:hsl(240 5% 40%)}
.ad-input:focus{outline:0;border-color:hsl(var(--ring)/.7);box-shadow:0 0 0 3px hsl(var(--ring)/.18)}
select.ad-input option{background:var(--ad-card);color:var(--ad-text)}
textarea.ad-input{min-height:88px;resize:vertical}
.ad-form input[type=checkbox]{width:16px;height:16px;accent-color:hsl(var(--primary))}
.ad-search{position:relative;min-width:220px}
.ad-search .icon{position:absolute;left:.7rem;top:50%;transform:translateY(-50%);color:var(--ad-muted);pointer-events:none}
.ad-search input{padding-left:2.1rem;min-height:36px;font-size:.8125rem}
.ad-search kbd{position:absolute;right:.5rem;top:50%;transform:translateY(-50%);padding:.05rem .4rem;border-radius:4px;border:1px solid var(--ad-line-2);font:500 .6875rem var(--font-mono);color:var(--ad-muted);pointer-events:none}
.ad-btn{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;min-height:40px;padding:.5rem 1rem;border:1px solid var(--ad-line-2);border-radius:var(--radius);
  background:hsl(var(--secondary));color:var(--ad-text);cursor:pointer;font:500 .8125rem var(--font-ui);white-space:nowrap;
  transition:background .15s var(--ease),border-color .15s var(--ease),opacity .15s var(--ease)}
.ad-btn:hover{background:hsl(240 3.7% 20%);color:var(--ad-text)}
.ad-btn.primary{background:hsl(var(--primary));color:hsl(var(--primary-foreground));border-color:transparent}
.ad-btn.primary:hover{background:hsl(var(--primary)/.88);color:hsl(var(--primary-foreground))}
.ad-btn.info{background:hsl(var(--info)/.14);color:hsl(217 95% 78%);border-color:hsl(var(--info)/.35)}
.ad-btn.info:hover{background:hsl(var(--info)/.22)}
.ad-btn.success{background:hsl(var(--success)/.14);color:hsl(152 65% 64%);border-color:hsl(var(--success)/.35)}
.ad-btn.success:hover{background:hsl(var(--success)/.22)}
.ad-btn.danger{background:hsl(var(--destructive)/.12);color:hsl(0 90% 78%);border-color:hsl(var(--destructive)/.35)}
.ad-btn.danger:hover{background:hsl(var(--destructive));color:#fff;border-color:transparent}
.ad-btn.warning{background:hsl(var(--warning)/.14);color:hsl(38 95% 68%);border-color:hsl(var(--warning)/.35)}
.ad-btn.warning:hover{background:hsl(var(--warning)/.22)}
.ad-btn.dark{background:hsl(var(--muted))}
.ad-btn.ghost{background:transparent;border-color:var(--ad-line-2)}
.ad-btn.ghost:hover{background:hsl(var(--muted)/.7)}
.ad-btn.sm{min-height:34px;padding:.3rem .7rem;font-size:.75rem}
.ad-actions{display:flex;gap:.4rem;flex-wrap:wrap}
.ad-actions form{margin:0}

/* ---------- Alerts ---------- */
.ad-alert{display:flex;align-items:center;gap:.7rem;margin-bottom:1.25rem;padding:.8rem 1rem;border-radius:var(--radius);font-size:.8125rem;
  color:hsl(152 65% 70%);background:hsl(var(--success)/.08);border:1px solid hsl(var(--success)/.3);animation:slide .25s var(--ease)}
.ad-alert.warn{color:hsl(38 95% 72%);background:hsl(var(--warning)/.08);border-color:hsl(var(--warning)/.3)}
@keyframes slide{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}

@media(prefers-reduced-motion:reduce){
  *,*::before,*::after{transition:none!important;animation:none!important;scroll-behavior:auto!important}
}
  </style>
<aside class="ad-sidebar" id="adSidebar" aria-label="Admin navigation">
  <a class="ad-brand" href="admin.php"><span class="mark"><?= icon('gamepad', 22) ?></span><?= e(CLUB_NAME) ?></a>
  <hr class="ad-hr">
  <ul class="ad-nav">
    <li class="ad-nav-label">Manage</li>
    <?php foreach ($titles as $key => $label): ?>
      <li><a href="admin.php?view=<?= $key ?>"<?= $view === $key ? ' aria-current="page"' : '' ?>>
        <?= icon($navIcons[$key], 20) ?><?= e($label) ?>
        <?php if ($key === 'users' && $pendingCount > 0): ?><span class="count" aria-label="<?= (int)$pendingCount ?> pending"><?= (int)$pendingCount ?></span><?php endif; ?>
      </a></li>
    <?php endforeach; ?>
  </ul>
  <div class="ad-side-foot">
    <a class="ad-btn primary" href="index.php" target="_blank" rel="noopener"><?= icon('arrow', 16) ?> View site</a>
    <a class="ad-btn ghost" href="logout.php"><?= icon('logout', 16) ?> Logout</a>
  </div>
</aside>
<div class="ad-scrim"></div>

<main class="ad-main">
  <div class="ad-top">
    <div style="display:flex;align-items:center;gap:.8rem">
      <button class="ad-burger" type="button" aria-label="Open menu" aria-expanded="false"><?= icon('menu', 22) ?></button>
      <div>
        <div class="ad-crumbs">Admin / <b><?= e($titles[$view]) ?></b></div>
        <h1><?= e($titles[$view]) ?></h1>
      </div>
    </div>
    <div class="ad-top-actions">
      <span class="ad-chip"><span class="ad-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></span><?= e($adminName) ?></span>
    </div>
  </div>
  <?php if ($message): ?>
    <div class="ad-alert<?= $flashType === 'warn' ? ' warn' : '' ?>" role="status"><?= icon($flashType === 'warn' ? 'alert' : 'check', 20) ?><div><?= $message ?></div></div>
  <?php endif; ?>