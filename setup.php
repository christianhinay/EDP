<?php
require_once __DIR__.'/auth.php';
$count=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
if($count>0){exit('An administrator already exists. Delete setup.php for security.');}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$name=trim($_POST['full_name']??'');$username=trim($_POST['username']??'');$pw=$_POST['password']??'';
if(!$name||!preg_match('/^[A-Za-z0-9_.-]{3,50}$/',$username)||strlen($pw)<8||!preg_match('/[A-Z]/',$pw)||!preg_match('/[a-z]/',$pw)||!preg_match('/[0-9]/',$pw)||!preg_match('/[^A-Za-z0-9]/',$pw))$error='Enter a name, valid username, and strong password (8+ characters with uppercase, lowercase, number, symbol).';
else{try{$s=$pdo->prepare("INSERT INTO users(full_name,username,password_hash,role) VALUES(?,?,?,'admin')");$s->execute([$name,$username,password_hash($pw,PASSWORD_DEFAULT)]);header('Location:index.php');exit;}catch(PDOException $e){$error='Username already exists.';}}}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Concep FixTrack Setup</title><link rel="stylesheet" href="style.css"></head><body class="login-page"><section class="login-card"><h1>Initial Admin Setup</h1><p class="muted">Create the first administrator account.</p><?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><label>Full Name</label><input name="full_name" required><label>Username</label><input name="username" required><label>Password</label><input type="password" name="password" required><button class="primary full">Create Admin</button></form></section></body></html>
