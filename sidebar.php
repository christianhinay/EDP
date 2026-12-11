<?php
$sidebarRole    = $_SESSION['role'] ?? 'client';
$sidebarIsAdmin = $sidebarRole === 'admin';
$sidebarCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '');

function nav_active(string $page, string $current): string
{
    return $page === $current ? ' class="active"' : '';
}
?>
<aside class="sidebar" id="sidebar">
    <div class="side-brand">
        <span class="brand-mark">CFT</span>
        <div><b>Concep <span>FixTrack</span></b></div>
    </div>

    <nav aria-label="Main navigation">
        <a href="dashboard.php" <?= nav_active('dashboard.php', $sidebarCurrent) ?>>
            <span class="nav-ico">⌂</span><span>Dashboard</span>
        </a>

        <?php if (!$sidebarIsAdmin): ?>
        <a href="new_request.php" <?= nav_active('new_request.php', $sidebarCurrent) ?>>
            <span class="nav-ico">＋</span><span>New Request</span>
        </a>
        <?php endif; ?>

        <a href="track.php" <?= nav_active('track.php', $sidebarCurrent) ?>>
            <span class="nav-ico">⌕</span><span>Track Repair</span>
        </a>

        <?php if ($sidebarIsAdmin): ?>
        <a href="admin.php" <?= nav_active('admin.php', $sidebarCurrent) ?>>
            <span class="nav-ico">⚙</span><span>Manage Requests</span>
        </a>
        <?php endif; ?>

        <a href="profile.php" <?= nav_active('profile.php', $sidebarCurrent) ?>>
            <span class="nav-ico">◎</span><span>Profile</span>
        </a>

        <a href="logout.php">
            <span class="nav-ico">↪</span><span>Logout</span>
        </a>
    </nav>
</aside>
