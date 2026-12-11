<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_login();
$me = current_user();
if (!$me || ($me['status'] ?? '') !== 'active') {
    session_destroy();
    header('Location:index.php');
    exit;
}
$isAdmin = $me['role'] === 'admin';

if ($isAdmin) {
    $stats = $pdo->query("SELECT COUNT(*) total, SUM(status='pending') pending, SUM(status='in_progress') progress, SUM(status='completed') completed, SUM(status='on_hold') hold, SUM(status='accepted') accepted, SUM(status='rejected') rejected FROM repair_requests")->fetch() ?: [];
    $s = $pdo->query("SELECT r.*,u.full_name client_name FROM repair_requests r JOIN clients c ON c.id=r.client_id JOIN users u ON u.id=c.user_id ORDER BY r.updated_at DESC,r.created_at DESC LIMIT 8");
} else {
    $s = $pdo->prepare("SELECT COUNT(*) total,SUM(status='pending') pending,SUM(status='in_progress') progress,SUM(status='completed') completed,SUM(status='on_hold') hold,SUM(status='accepted') accepted,SUM(status='rejected') rejected FROM repair_requests r JOIN clients c ON c.id=r.client_id WHERE c.user_id=?");
    $s->execute([$me['id']]);
    $stats = $s->fetch() ?: [];
    $s = $pdo->prepare("SELECT r.*,u.full_name client_name FROM repair_requests r JOIN clients c ON c.id=r.client_id JOIN users u ON u.id=c.user_id WHERE c.user_id=? ORDER BY r.updated_at DESC,r.created_at DESC LIMIT 8");
    $s->execute([$me['id']]);
}
$requests = $s->fetchAll();
function status_label(string $status): string { return ucwords(str_replace('_', ' ', $status)); }


/* ---- Extra data for the Vision dashboard cards (read-only queries) ---- */
$scopeJoin  = $isAdmin ? '' : ' JOIN clients c ON c.id=r.client_id';
$scopeWhere = $isAdmin ? '' : ' AND c.user_id=?';
$scopeArgs  = $isAdmin ? [] : [(int)$me['id']];
$chartLabels = []; $chartRequests = []; $chartDone = []; $doneThisMonth = 0;
try {
    $cursor = new DateTime('first day of this month');
    $cursor->setTime(0, 0, 0);
    $cursor->modify('-11 months');
    $firstDay = $cursor->format('Y-m-d');
    $months = [];
    for ($i = 0; $i < 12; $i++) {
        $months[$cursor->format('Y-m')] = ['label' => $cursor->format('M'), 'total' => 0, 'done' => 0];
        $cursor->modify('+1 month');
    }
    $q = $pdo->prepare("SELECT DATE_FORMAT(r.created_at,'%Y-%m') ym, COUNT(*) total, SUM(r.status='completed') done FROM repair_requests r{$scopeJoin} WHERE r.created_at >= ?{$scopeWhere} GROUP BY ym");
    $q->execute(array_merge([$firstDay], $scopeArgs));
    foreach ($q->fetchAll() as $row) {
        if (isset($months[$row['ym']])) {
            $months[$row['ym']]['total'] = (int)$row['total'];
            $months[$row['ym']]['done']  = (int)$row['done'];
        }
    }
    foreach ($months as $m) { $chartLabels[] = $m['label']; $chartRequests[] = $m['total']; $chartDone[] = $m['done']; }

    $q = $pdo->prepare("SELECT COUNT(*) FROM repair_requests r{$scopeJoin} WHERE r.status='completed' AND DATE_FORMAT(r.updated_at,'%Y-%m')=?{$scopeWhere}");
    $q->execute(array_merge([date('Y-m')], $scopeArgs));
    $doneThisMonth = (int)$q->fetchColumn();
} catch (Throwable $e) { /* charts simply stay empty */ }

$activity = []; $unreadCount = 0;
try {
    $q = $pdo->prepare('SELECT id, repair_request_id, title, message, is_read, created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC, id DESC LIMIT 5');
    $q->execute([(int)$me['id']]);
    $activity = $q->fetchAll();
    $q = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
    $q->execute([(int)$me['id']]);
    $unreadCount = (int)$q->fetchColumn();
} catch (Throwable $e) { /* activity card shows its empty state */ }

$nTotal = (int)($stats['total'] ?? 0);
$nPending = (int)($stats['pending'] ?? 0);
$nAccepted = (int)($stats['accepted'] ?? 0);
$nProgress = (int)($stats['progress'] ?? 0);
$nCompleted = (int)($stats['completed'] ?? 0);
$nHold = (int)($stats['hold'] ?? 0);
$nRejected = (int)($stats['rejected'] ?? 0);

$completionPct = $nTotal ? (int)round($nCompleted / $nTotal * 100) : 0;
$gaugeOffset = number_format(251.33 * (1 - $completionPct / 100), 2, '.', '');
$nActive = $nPending + $nAccepted + $nProgress + $nHold;
$ringFill = number_format(($nTotal ? min(1, $nActive / $nTotal) : 0) * 226.19, 2, '.', '');

$barItems = [
    ['pending', 'Pending', $nPending], ['accepted', 'Accepted', $nAccepted], ['progress', 'In progress', $nProgress],
    ['completed', 'Completed', $nCompleted], ['hold', 'On hold', $nHold], ['rejected', 'Rejected', $nRejected],
];
$barMax = max(1, $nPending, $nAccepted, $nProgress, $nCompleted, $nHold, $nRejected);

$lastMonth = $chartRequests ? (int)end($chartRequests) : 0;
$prevMonth = count($chartRequests) > 1 ? (int)$chartRequests[count($chartRequests) - 2] : 0;
if ($prevMonth > 0) {
    $delta = (int)round(($lastMonth - $prevMonth) / $prevMonth * 100);
    $deltaHtml = $delta >= 0
        ? '<span class="up">(+' . $delta . '%)</span> more than last month'
        : '<span class="down">(' . $delta . '%)</span> less than last month';
} elseif ($lastMonth > 0) {
    $deltaHtml = '<span class="up">(+' . $lastMonth . ')</span> new this month';
} else {
    $deltaHtml = 'No new requests this month yet';
}
$chartJson = json_encode([
    'labels' => $chartLabels,
    'series' => [
        ['name' => 'Requests',  'color' => '#0075ff', 'values' => $chartRequests],
        ['name' => 'Completed', 'color' => '#21d4fd', 'values' => $chartDone],
    ],
], JSON_UNESCAPED_UNICODE);
$firstName = trim((string)($me['full_name'] ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Concep FixTrack | Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="vision.css">
</head>
<body data-live-page="dashboard" data-live-role="<?= $isAdmin ? 'admin' : 'client' ?>">
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>
    <linearGradient id="vGaugeGrad" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#0075ff"/><stop offset="1" stop-color="#21d4fd"/></linearGradient>
    <linearGradient id="vRingGrad" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#01b574"/><stop offset="1" stop-color="#21d4fd"/></linearGradient>
</defs></svg>
<div class="app-shell">
<?php include __DIR__ . '/topnav.php'; ?>
<main class="main">
    <div class="content">

        <section class="stats dashboard-stats" aria-label="Repair statistics">
            <div class="stat" data-stat-card="total"><span class="stat-icon blue"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2.5"/><path d="M9 4.5h6V7H9zM9 12h6M9 16h4"/></svg></span><b data-stat="total"><?= $nTotal ?></b><small>Total Requests</small><span class="stat-caption">All recorded repair requests</span></div>
            <div class="stat" data-stat-card="pending"><span class="stat-icon yellow"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg></span><b data-stat="pending"><?= $nPending ?></b><small>Pending</small><span class="stat-caption">Waiting for admin action</span></div>
            <div class="stat" data-stat-card="progress"><span class="stat-icon orange"><svg viewBox="0 0 24 24"><path d="M20 12a8 8 0 1 1-2.4-5.7"/><path d="M20 4v4.5h-4.5"/></svg></span><b data-stat="progress"><?= $nProgress ?></b><small>In Progress</small><span class="stat-caption">Currently being worked on</span></div>
            <div class="stat" data-stat-card="completed"><span class="stat-icon green"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="m8.5 12.3 2.4 2.4 4.6-5"/></svg></span><b data-stat="completed"><?= $nCompleted ?></b><small>Completed</small><span class="stat-caption">Repairs marked complete</span></div>
        </section>

        <div class="vgrid vrow-1">
            <section class="vcard vwelcome">
                <div class="vwelcome-copy">
                    <small>Welcome back,</small>
                    <h2><?= h($firstName !== '' ? $firstName : ($isAdmin ? 'Admin' : 'there')) ?></h2>
                    <p><?= $isAdmin ? 'New client requests appear here automatically. Review them and update statuses from one place.' : 'Glad to see you again! Every repair step stays visible and synced in real time.' ?></p>
                </div>
                <div class="vwelcome-foot">
                    <?php if (!$isAdmin): ?><a class="button primary" href="new_request.php">＋ Request a Repair</a><?php endif; ?>
                    <a class="tap" href="<?= $isAdmin ? 'admin.php' : 'track.php' ?>"><?= $isAdmin ? 'Manage requests' : 'Track my repairs' ?> →</a>
                </div>
                <div class="hero-orbit" aria-hidden="true">
                    <div class="orbit-ring ring-one"></div>
                    <div class="orbit-ring ring-two"></div>
                    <div class="orbit-core">CFT</div>
                    <span class="orbit-node node-one">📱</span>
                    <span class="orbit-node node-two">💻</span>
                    <span class="orbit-node node-three">⌚</span>
                </div>
            </section>

            <section class="vcard">
                <div class="vcard-head"><div><h3 class="vcard-title">Completion Rate</h3><p class="vcard-sub">From all requests</p></div></div>
                <div class="vgauge-wrap">
                    <svg class="vgauge-svg" viewBox="0 0 200 108" aria-hidden="true">
                        <path class="vgauge-track" d="M20 100A80 80 0 0 1 180 100"/>
                        <path class="vgauge-fill" data-vgauge d="M20 100A80 80 0 0 1 180 100" stroke-dasharray="251.33" stroke-dashoffset="<?= $gaugeOffset ?>"/>
                    </svg>
                    <span class="vgauge-badge">✓</span>
                </div>
                <div class="vgauge-readout"><small>0%</small><div><b data-vpct><?= $completionPct ?>%</b><span>Based on all requests</span></div><small>100%</small></div>
            </section>

            <section class="vcard">
                <div class="vcard-head"><div><h3 class="vcard-title">Request Pipeline</h3><p class="vcard-sub">Open work right now</p></div></div>
                <div class="vpipe-body">
                    <div class="vpipe-boxes">
                        <div class="vbox"><small>Pending</small><b><span data-stat="pending"><?= $nPending ?></span> <em>requests</em></b></div>
                        <div class="vbox"><small>In progress</small><b><span data-stat="progress"><?= $nProgress ?></span> <em>requests</em></b></div>
                    </div>
                    <div class="vring">
                        <svg viewBox="0 0 120 120" aria-hidden="true">
                            <circle class="vring-track" cx="60" cy="60" r="48" stroke-dasharray="226.19 301.59" transform="rotate(135 60 60)"/>
                            <circle class="vring-fill" data-vring cx="60" cy="60" r="48" stroke-dasharray="<?= $ringFill ?> 301.59" transform="rotate(135 60 60)"/>
                        </svg>
                        <div class="vring-center"><small>Active</small><b data-vactive><?= $nActive ?></b><span>Open requests</span></div>
                    </div>
                </div>
            </section>
        </div>

        <div class="vgrid vrow-2">
            <section class="vcard">
                <div class="vcard-head"><div><h3 class="vcard-title">Repair Overview</h3><p class="vcard-sub"><?= $deltaHtml ?></p></div></div>
                <div class="vchart" data-chart="<?= h($chartJson) ?>"></div>
                <div class="vlegend"><span><i style="background:#0075ff"></i>Requests received</span><span><i style="background:#21d4fd"></i>Completed</span></div>
            </section>

            <section class="vcard">
                <div class="vcard-head"><div><h3 class="vcard-title">Status Breakdown</h3><p class="vcard-sub"><span class="up">(<?= $nActive ?>)</span> open requests now</p></div></div>
                <div class="vbars">
                    <?php foreach ($barItems as [$key, $label, $val]): ?>
                    <div class="vbar"><span class="vbar-val" data-stat="<?= $key ?>"><?= $val ?></span><span class="vbar-col" data-vbar="<?= $key ?>" style="--h:<?= max(4, (int)round($val / $barMax * 100)) ?>%"></span><span class="vbar-lbl"><?= h($label) ?></span></div>
                    <?php endforeach; ?>
                </div>
                <div class="vmini">
                    <?php foreach ([['pending','Pending','◷',$nPending],['progress','In progress','↻',$nProgress],['completed','Completed','✓',$nCompleted],['rejected','Rejected','✕',$nRejected]] as [$key, $label, $ico, $val]):
                        $share = $nTotal ? (int)round($val / $nTotal * 100) : 0; ?>
                    <div class="vmini-item"><small><span class="vmini-ico"><?= $ico ?></span><?= h($label) ?></small><b data-vshare><?= $share ?>%</b><div class="vmeter" data-vmeter="<?= $key ?>" style="--w:<?= $share ?>%"><span></span></div></div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>

        <div class="vgrid vrow-3">
            <section class="vcard">
                <div class="vcard-head">
                    <div><h3 class="vcard-title">Latest repair requests</h3><p class="vcard-sub"><span class="up">✓ <?= $doneThisMonth ?> done</span> this month</p></div>
                    <?php if (!$isAdmin): ?><a class="button primary small-btn" href="new_request.php">＋ New Request</a><?php else: ?><a class="vcard-link" href="admin.php">VIEW ALL →</a><?php endif; ?>
                </div>
                <div class="table-wrap dashboard-table">
                    <table>
                        <thead><tr><th>ID</th><?php if($isAdmin):?><th>Client</th><?php endif;?><th>Gadget</th><th>Issue</th><th>Status</th><th>Last Update</th><th>Details</th></tr></thead>
                        <tbody id="dashboardRequestsBody">
                        <?php foreach($requests as $r): ?>
                            <tr>
                                <td><span class="request-id">#<?=str_pad((string)$r['id'],3,'0',STR_PAD_LEFT)?></span></td>
                                <?php if($isAdmin): ?><td><?=h($r['client_name'])?></td><?php endif; ?>
                                <td><strong><?=h($r['gadget_type'])?></strong><br><small><?=h($r['brand'].' '.$r['model'])?></small></td>
                                <td class="description"><?=h($r['issue'])?></td>
                                <td><span class="badge <?=h($r['status'])?>"><?=h(status_label($r['status']))?></span></td>
                                <td><?=h(date('M d, Y g:i A',strtotime($r['updated_at'] ?? $r['created_at'])))?></td><td><a class="button primary small-btn" href="repair_details.php?id=<?=(int)$r['id']?>">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(!$requests): ?><tr><td colspan="<?= $isAdmin ? 7 : 6 ?>" class="empty">No repair requests yet. Your new activity will appear here.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="vcard">
                <div class="vcard-head"><div><h3 class="vcard-title">Recent Activity</h3><p class="vcard-sub"><?= $unreadCount > 0 ? '<span class="up">' . $unreadCount . ' unread</span> notification' . ($unreadCount === 1 ? '' : 's') : 'You are all caught up' ?></p></div><a class="vcard-link" href="notifications.php">VIEW ALL →</a></div>
                <?php if ($activity): ?>
                <ul class="vtl">
                    <?php foreach ($activity as $a): ?>
                    <li class="<?= $a['is_read'] ? '' : 'unread' ?>">
                        <span class="vtl-dot"><?= $a['is_read'] ? '●' : '✦' ?></span>
                        <div>
                            <a href="<?= $a['repair_request_id'] ? 'repair_details.php?id=' . (int)$a['repair_request_id'] : 'notifications.php' ?>"><?= h($a['title']) ?></a>
                            <p><?= h($a['message']) ?></p>
                            <small><?= h(date('M d, Y · g:i A', strtotime($a['created_at']))) ?></small>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <div class="vtl-empty">No activity yet. Updates will show up here.</div>
                <?php endif; ?>
            </section>
        </div>

    </div>
</main>
</div>
<div id="toastStack"></div>
<script src="script.js"></script>
<script src="live.js"></script>
</body>
</html>
