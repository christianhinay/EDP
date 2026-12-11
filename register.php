<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $pw = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($name === '' || $username === '' || $pw === '') {
        $error = 'Please complete all required fields.';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
        $error = 'Username must be 3–50 characters (letters, numbers, dot, dash, underscore).';
    } elseif (strlen($pw) < 8 || !preg_match('/[A-Z]/', $pw) || !preg_match('/[a-z]/', $pw) || !preg_match('/[0-9]/', $pw) || !preg_match('/[^A-Za-z0-9]/', $pw)) {
        $error = 'Password must be 8+ characters and include uppercase, lowercase, number, and symbol.';
    } elseif ($pw !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare("INSERT INTO users(full_name,username,password_hash,role) VALUES(?,?,?,'client')");
            $s->execute([$name, $username, password_hash($pw, PASSWORD_DEFAULT)]);
            $uid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO clients(user_id) VALUES(?)')->execute([$uid]);
            $pdo->commit();
            $success = true;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Username is already taken or account could not be created.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Concep FixTrack | Create Client Account</title>
<link rel="stylesheet" href="style.css">
</head>
<body class="login-page register-bg">
<section class="login-card register-card">
    <div class="brand">
        <span class="brand-mark">CFT</span>
        <div><b>Concep <span>FixTrack</span></b><small>Gadget Repair &amp; Tracking</small></div>
    </div>

    <span class="hero-kicker"><span class="hero-dot"></span> NEW CLIENT</span>
    <h1>Create Client Account</h1>
    <p class="muted register-intro">Create your account to request gadget repairs and track every status update.</p>

    <?php if (!empty($success)): ?>
        <div class="alert success">Account created successfully. You can now <a href="index.php">log in</a>.</div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert error"><?=h($error)?></div>
    <?php endif; ?>

    <form method="post" id="registerForm" data-ft-loading="register">
        <input type="hidden" name="csrf" value="<?=h(csrf_token())?>">

        <label for="full_name">Full Name</label>
        <input id="full_name" name="full_name" required autocomplete="name" value="<?=h($_POST['full_name'] ?? '')?>" placeholder="Enter your full name">

        <label for="username">Username</label>
        <input id="username" name="username" required autocomplete="username" value="<?=h($_POST['username'] ?? '')?>" placeholder="Choose a username">

        <label for="password">Password</label>
        <div class="password-field">
            <input id="password" type="password" name="password" required autocomplete="new-password" placeholder="Create a strong password">
            <button class="eye" type="button" data-toggle-password="password" aria-label="Show password">◉</button>
        </div>

        <div class="register-strength" id="registerStrength">
            <div class="strength-head"><strong>Password strength</strong><span id="strengthStatus">Enter a password</span></div>
            <div class="strength-track"><span id="strengthBar"></span></div>
            <div class="strength-help">Your password requires all 5:</div>
            <div class="strength-reqs">
                <span id="rLength">◌ At least 8 characters</span>
                <span id="rUpper">◌ Uppercase letter (A–Z)</span>
                <span id="rLower">◌ Lowercase letter (a–z)</span>
                <span id="rNumber">◌ Number (0–9)</span>
                <span id="rSymbol">◌ Special symbol (!@#$)</span>
            </div>
        </div>

        <label for="confirm_password">Confirm Password</label>
        <div class="password-field">
            <input id="confirm_password" type="password" name="confirm_password" required autocomplete="new-password" placeholder="Re-enter your password">
            <button class="eye" type="button" data-toggle-password="confirm_password" aria-label="Show password">◉</button>
        </div>
        <div class="confirm-live" id="confirmLive" aria-live="polite"></div>

        <button class="primary full" type="submit">Create Account <span>→</span></button>
    </form>

    <p class="center muted small">Already registered? <a href="index.php">Back to login</a></p>
</section>

<script src="script.js"></script>
<script src="loading.js"></script>
<script>
(function(){
    const pw = document.getElementById('password');
    const confirm = document.getElementById('confirm_password');
    const status = document.getElementById('strengthStatus');
    const bar = document.getElementById('strengthBar');
    const box = document.getElementById('registerStrength');
    const live = document.getElementById('confirmLive');
    const checks = {
        length: document.getElementById('rLength'),
        upper: document.getElementById('rUpper'),
        lower: document.getElementById('rLower'),
        number: document.getElementById('rNumber'),
        symbol: document.getElementById('rSymbol')
    };

    function mark(el, ok){
        el.classList.toggle('valid', ok);
        el.textContent = (ok ? '✓ ' : '◌ ') + el.textContent.replace(/^[✓◌]\s*/, '');
    }

    function strongState(){
        const value = pw.value;
        const result = {
            length: value.length >= 8,
            upper: /[A-Z]/.test(value),
            lower: /[a-z]/.test(value),
            number: /[0-9]/.test(value),
            symbol: /[^A-Za-z0-9]/.test(value)
        };
        Object.keys(result).forEach(k => mark(checks[k], result[k]));
        const score = Object.values(result).filter(Boolean).length;

        if (!value) {
            status.textContent = 'Enter a password';
            status.className = '';
            bar.style.width = '0%';
            bar.className = '';
            box.className = 'register-strength';
        } else if (score <= 2) {
            status.textContent = 'Weak';
            status.className = 'weak';
            bar.style.width = '35%';
            bar.className = 'weak';
            box.className = 'register-strength weak-box';
        } else if (score < 5) {
            status.textContent = 'Almost strong';
            status.className = 'almost';
            bar.style.width = '70%';
            bar.className = 'almost';
            box.className = 'register-strength almost-box';
        } else {
            status.textContent = 'Strong ✓';
            status.className = 'strong';
            bar.style.width = '100%';
            bar.className = 'strong';
            box.className = 'register-strength strong-box';
        }
        updateConfirm();
    }

    function updateConfirm(){
        if (!confirm.value) {
            live.textContent = '';
            live.className = 'confirm-live';
            return;
        }
        if (pw.value === confirm.value) {
            live.textContent = '✓ Passwords match';
            live.className = 'confirm-live match';
        } else {
            live.textContent = '× Passwords do not match';
            live.className = 'confirm-live no-match';
        }
    }

    pw.addEventListener('input', strongState);
    confirm.addEventListener('input', updateConfirm);
    strongState();
})();
</script>
</body>
</html>
