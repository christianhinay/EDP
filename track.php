<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_login();
$me = current_user();
$admin = ($me['role'] ?? '') === 'admin';
$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';

$sql = "SELECT r.*,u.full_name client_name FROM repair_requests r JOIN clients c ON c.id=r.client_id JOIN users u ON u.id=c.user_id WHERE 1=1";
$args = [];
if (!$admin) { $sql .= " AND c.user_id=?"; $args[] = $me['id']; }
if ($q !== '') { $sql .= " AND (CAST(r.id AS CHAR) LIKE ? OR r.gadget_type LIKE ? OR r.brand LIKE ? OR r.model LIKE ? OR r.issue LIKE ?)"; $like = "%$q%"; array_push($args,$like,$like,$like,$like,$like); }
$valid = ['pending','accepted','rejected','in_progress','completed','on_hold'];
if (in_array($status, $valid, true)) { $sql .= " AND r.status=?"; $args[] = $status; }
$sql .= " ORDER BY r.updated_at DESC,r.created_at DESC";
$s = $pdo->prepare($sql); $s->execute($args); $rows = $s->fetchAll();
function status_label(string $s): string { return ucwords(str_replace('_',' ',$s)); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Concep FixTrack | Track Repair</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="vision.css">
</head>
<body data-live-page="track" data-live-role="<?= $admin ? 'admin' : 'client' ?>">
<div class="app-shell">
<?php include __DIR__ . '/topnav.php'; ?>
<main class="main">
    <div class="content">
        <div class="page-title-row">
            <div>
                <div class="page-kicker"><span class="kicker-dot"></span> LIVE REPAIR TRACKER</div>
                <h1>Track Repair Status</h1>
                <p class="muted title-subtitle">Review your repair status, quotation, and service schedule.</p>
            </div>
          
        </div>

        <?php if (($_GET['success'] ?? '') === 'created'): ?>
            <div class="alert success">Repair request submitted successfully. Your request is now <strong>Pending</strong>.</div>
        <?php endif; ?>

        <form class="search-row tracker-search" method="get">
            <div class="search-box"><span>⌕</span><input name="q" value="<?=h($q)?>" placeholder="Search by Repair ID, gadget, brand, model, or issue"></div>
            <select name="status"><option value="">All statuses</option><?php foreach($valid as $v):?><option value="<?=h($v)?>" <?=$status===$v?'selected':''?>><?=h(status_label($v))?></option><?php endforeach;?></select>
            <button class="primary" type="submit">Search</button>
            <a class="button secondary" href="track.php">Reset</a>
        </form>

        <div class="tracker-note"><span>⌁</span> The page checks the server in the background so the latest status can appear without a manual refresh.</div>

        <div class="table-wrap tracker-table">
            <table>
                <thead><tr><th>ID</th><?php if($admin):?><th>Client</th><?php endif;?><th>Gadget</th><th>Issue</th><th>Status</th><th>Last Update</th><th>Details</th></tr></thead>
                <tbody id="trackRequestsBody">
                <?php foreach($rows as $r): ?>
                    <tr>
                        <td><span class="request-id">#<?=str_pad((string)$r['id'],3,'0',STR_PAD_LEFT)?></span></td>
                        <?php if($admin):?><td><?=h($r['client_name'])?></td><?php endif;?>
                        <td><strong><?=h($r['gadget_type'])?></strong><br><small><?=h($r['brand'].' '.$r['model'])?></small></td>
                        <td class="description"><strong><?=h($r['issue_category']??'')?></strong><br><?=h($r['issue'])?></td>
                        <td><span class="badge <?=h($r['status'])?>"><?=h(status_label($r['status']))?></span></td>
                        <td><?=h(date('M d, Y g:i A',strtotime($r['updated_at'] ?? $r['created_at'])))?></td><td><a class="button primary small-btn" href="repair_details.php?id=<?=(int)$r['id']?>">View</a></td>
                    </tr>
                <?php endforeach;?>
                <?php if(!$rows):?><tr><td colspan="<?=$admin?7:6?>" class="empty">No matching repair requests.</td></tr><?php endif;?>
                </tbody>
            </table>
        </div>
    </div>
</main>
</div>
<div id="toastStack"></div>
<script src="script.js"></script>

</body>
</html>
