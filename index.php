<?php
require_once __DIR__.'/auth.php';
if (!empty($_SESSION['user_id'])) { header('Location: dashboard.php'); exit; }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $username=trim($_POST['username']??''); $password=$_POST['password']??'';
    $s=$pdo->prepare('SELECT id,full_name,username,password_hash,role,status FROM users WHERE username=? LIMIT 1');
    $s->execute([$username]); $u=$s->fetch();
    if (!$u || $u['status']!=='active' || !password_verify($password,$u['password_hash'])) $error='Username or password is incorrect, or the account is inactive.';
    else {
        session_regenerate_id(true);
        $_SESSION['user_id']=(int)$u['id']; $_SESSION['role']=$u['role'];
        log_activity('LOGIN','Successful login');
        header('Location: dashboard.php'); exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Concep FixTrack | Gadget Repair &amp; Tracking</title>
<link rel="stylesheet" href="style.css">
</head>
<body class="login-page">
<div class="login-wrap">

    <section class="login-hero">
        <div class="hero-kicker"><span class="hero-dot"></span> SMART REPAIR MANAGEMENT</div>
        <div class="brand" style="margin-top:24px">
            <span class="brand-mark">CFT</span>
            <div><b>Concep <span>FixTrack</span></b><small>Gadget Repair &amp; Tracking System</small></div>
        </div>
        <h2>Repair smarter.<br><span>Track every step.</span></h2>
        <p>One clean workspace for submitting repair requests, managing service status, and keeping every gadget repair easy to follow.</p>

        <div class="hero-metrics">
            <div class="hero-metric"><b>01</b><small>Submit a request</small></div>
            <div class="hero-metric"><b>02</b><small>Track the status</small></div>
            <div class="hero-metric"><b>03</b><small>Complete the repair</small></div>
        </div>
    </section>

    <section class="login-card">
        <div class="brand">
            <span class="brand-mark">CFT</span>
            <div><b>Concep <span>FixTrack</span></b><small>Welcome to your repair workspace</small></div>
        </div>

        <h1>Welcome back</h1>
        <p class="muted">Log in to continue to your dashboard.</p>

        <?php if($error): ?><div class="alert error"><?=h($error)?></div><?php endif; ?>

        <form method="post" id="loginForm" data-ft-loading="signin">
            <input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
            <label for="username">Username</label>
            <input id="username" name="username" autocomplete="username" placeholder="Enter username" required>

            <label for="password">Password</label>
            <div class="password-field">
                <input id="password" name="password" type="password" autocomplete="current-password" placeholder="Enter password" required>
                <button class="eye" type="button" data-toggle-password="password" aria-label="Show password">◉</button>
            </div>

            <button class="primary full" type="submit">Sign in <span aria-hidden="true">→</span></button>
        </form>

        <p class="center muted small">Client account? <a href="register.php">Create an account</a></p>
    </section>
</div>
<script src="script.js"></script>
<script src="loading.js"></script>
</body>
</html>
