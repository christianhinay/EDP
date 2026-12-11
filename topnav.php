<?php
/* Concep FixTrack navigation — Vision-style sidebar + top bar.
   Same include name as before, so every page keeps working. */
$navRole = $_SESSION['role'] ?? 'client';
$navIsAdmin = $navRole === 'admin';
$navCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '');
function top_nav_active(string $page, string $current): string {
    return $page === $current ? ' active' : '';
}
$navIcons = [
    'home'   => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9.5h13V10"/><path d="M10 19.5v-5h4v5"/>',
    'plus'   => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
    'track'  => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
    'manage' => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8M8 13h8M8 17h4"/>',
    'bell'   => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
    'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20c.8-4 3.8-6 7.5-6s6.7 2 7.5 6"/>',
    'logout' => '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/><path d="M10 16l-4-4 4-4M6 12h10"/>',
];
function nav_icon(array $icons, string $name): string {
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . ($icons[$name] ?? '') . '</svg>';
}
$navTitles = [
    'dashboard.php' => 'Dashboard', 'new_request.php' => 'Request Gadget', 'track.php' => 'Track Repair',
    'admin.php' => 'Manage Requests', 'profile.php' => 'Profile', 'notifications.php' => 'Notifications',
    'repair_details.php' => 'Repair Details',
];
$navTitle = $navTitles[$navCurrent] ?? 'Dashboard';
?>
<aside class="vsb" id="navLinks" aria-label="Main navigation">
    <a class="vsb-brand" href="dashboard.php" aria-label="Concep FixTrack dashboard">
        <span class="brand-orb">CFT</span>
        <span class="vsb-brand-copy"><strong>CONCEP <span>FIXTRACK</span></strong></span>
    </a>
    <div class="vsb-divider"></div>

    <nav class="vsb-nav">
        <a href="dashboard.php" class="vsb-link<?= top_nav_active('dashboard.php', $navCurrent) ?>">
            <span class="vsb-ico"><?= nav_icon($navIcons, 'home') ?></span><span>Dashboard</span>
        </a>
        <?php if (!$navIsAdmin): ?>
        <a href="new_request.php" class="vsb-link<?= top_nav_active('new_request.php', $navCurrent) ?>">
            <span class="vsb-ico"><?= nav_icon($navIcons, 'plus') ?></span><span>Request Gadget</span>
        </a>
        <?php endif; ?>
        <a href="track.php" class="vsb-link<?= top_nav_active('track.php', $navCurrent) ?>">
            <span class="vsb-ico"><?= nav_icon($navIcons, 'track') ?></span><span>Track Repair</span>
        </a>
        <?php if ($navIsAdmin): ?>
        <a href="admin.php" class="vsb-link<?= top_nav_active('admin.php', $navCurrent) ?>">
            <span class="vsb-ico"><?= nav_icon($navIcons, 'manage') ?></span><span>Manage Requests</span>
        </a>
        <?php endif; ?>
        <a href="notifications.php" class="vsb-link<?= top_nav_active('notifications.php', $navCurrent) ?>">
            <span class="vsb-ico"><?= nav_icon($navIcons, 'bell') ?></span><span>Notifications</span>
        </a>

        <div class="vsb-label">ACCOUNT PAGES</div>
        <a href="profile.php" class="vsb-link<?= top_nav_active('profile.php', $navCurrent) ?>">
            <span class="vsb-ico"><?= nav_icon($navIcons, 'user') ?></span><span>Profile</span>
        </a>
        <a href="logout.php" class="vsb-link" data-confirm="Are you sure you want to log out?">
            <span class="vsb-ico"><?= nav_icon($navIcons, 'logout') ?></span><span>Logout</span>
        </a>
    </nav>

    <div class="vsb-help">
        <span class="vsb-help-icon">?</span>
        <strong><?= $navIsAdmin ? 'Need an overview?' : 'Need a repair?' ?></strong>
        <small><?= $navIsAdmin ? 'Review pending requests' : 'Submit a gadget request' ?></small>
        <a class="vsb-help-btn" href="<?= $navIsAdmin ? 'admin.php' : 'new_request.php' ?>"><?= $navIsAdmin ? 'MANAGE REQUESTS' : 'REQUEST NOW' ?></a>
    </div>
</aside>
<div class="vscrim" data-vscrim></div>

<header class="vtop" id="mainNav">
    <button class="nav-mobile-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="navLinks" aria-label="Open navigation">
        <span></span><span></span><span></span>
    </button>
    <div class="vtop-title">
        <small>Pages <i>/</i> <b><?= h($navTitle) ?></b></small>
        <strong><?= h($navTitle) ?></strong>
    </div>

    <div class="nav-right">
        <div class="notification-wrap" id="notificationWrap">
            <button class="notification-bell" id="notificationBell" type="button" aria-label="Open notifications" aria-expanded="false" aria-controls="notificationDropdown">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                <span class="notification-badge" id="notificationBadge" hidden></span>
            </button>
            <section class="notification-dropdown" id="notificationDropdown" hidden>
                <div class="notification-dropdown-head"><strong>Notifications<span class="notif-count" id="notificationCount" hidden></span></strong><a href="notifications.php">View all</a></div>
                <div class="notification-dropdown-list" id="notificationList"><div class="notification-empty">Loading notifications…</div></div>
            </section>
        </div>
        <div class="live-chip" title="Asynchronous live updates are active">
            <span class="live-pulse"></span>
            <span>Active</span>
        </div>
        <div class="nav-user">
            <span class="nav-avatar"><?= h(strtoupper(substr((string)($me['full_name'] ?? $_SESSION['role'] ?? 'F'), 0, 1))) ?></span>
            <div>
                <strong><?= h($me['full_name'] ?? 'Concep FixTrack User') ?></strong>
                <small><?= h(ucfirst($navRole)) ?></small>
            </div>
        </div>
    </div>
</header>
<script src="notifications.js" defer></script>
<script src="vision.js" defer></script>
