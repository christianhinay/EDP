<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_login();
$me=current_user();
$error='';
$message='';

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $name=trim($_POST['full_name']??'');
    $pw=$_POST['new_password']??'';
    $confirm=$_POST['confirm_password']??'';

    if($name===''){
        $error='Full name is required.';
    }elseif($pw!=='' && (strlen($pw)<8||!preg_match('/[A-Z]/',$pw)||!preg_match('/[a-z]/',$pw)||!preg_match('/[0-9]/',$pw)||!preg_match('/[^A-Za-z0-9]/',$pw))){
        $error='New password must be 8+ characters with uppercase, lowercase, number, and symbol.';
    }elseif($pw!==$confirm){
        $error='Passwords do not match.';
    }else{
        if($pw!==''){
            $s=$pdo->prepare('UPDATE users SET full_name=?,password_hash=? WHERE id=?');
            $s->execute([$name,password_hash($pw,PASSWORD_DEFAULT),$me['id']]);
        }else{
            $s=$pdo->prepare('UPDATE users SET full_name=? WHERE id=?');
            $s->execute([$name,$me['id']]);
        }
        $_SESSION['fullname'] = $name;
        $message='Profile updated successfully.';
        $me=current_user();
    }
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Concep FixTrack | My Profile</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="vision.css"></head>
<body>
<div class="app-shell">
<?php include __DIR__ . '/topnav.php'; ?>
<main class="main"><div class="content narrow profile-page">
    <div class="page-title-row"><div><div class="page-kicker"><span class="kicker-dot"></span> ACCOUNT</div><h1>My Profile</h1><p class="muted title-subtitle">Manage your Concep FixTrack account details and password.</p></div></div>
    <?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?>
    <?php if($message):?><div class="alert success"><?=h($message)?></div><?php endif;?>
    <div class="profile-grid">
        <section class="profile-hero panel">
            <div class="profile-avatar"><?=h(strtoupper(substr((string)$me['full_name'],0,1)))?></div>
            <span class="eyebrow">CONCEP FIXTRACK ACCOUNT</span>
            <h2><?=h($me['full_name'])?></h2>
            <p class="muted">@<?=h($me['username'])?></p>
            <span class="role-badge"><?=h(ucfirst($me['role']))?> account</span>
        </section>
        <form class="panel form-grid profile-form" method="post">
            <input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
            <label class="span-all">Full Name<input name="full_name" value="<?=h($me['full_name'])?>" required></label>
            <label>Username<input value="<?=h($me['username'])?>" disabled></label>
            <label>Account Type<input value="<?=h(ucfirst($me['role']))?>" disabled></label>
            <label class="span-all">New Password (optional)<input type="password" name="new_password" autocomplete="new-password" placeholder="Leave blank to keep current password"></label>
            <label class="span-all">Confirm New Password<input type="password" name="confirm_password" autocomplete="new-password"></label>
            <button class="primary span-all">Save Changes</button>
        </form>
    </div>
</div></main></div>
<script src="script.js"></script>
</body>
</html>
