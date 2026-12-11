<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax']);
    session_start();
}
require_once __DIR__ . '/db.php';
function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function require_login(): void {
    if (empty($_SESSION['user_id'])) { header('Location: index.php'); exit; }
}
function require_admin(): void {
    require_login();
    if (($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); exit('Access denied.'); }
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400); exit('Invalid form token. Refresh the page and try again.');
    }
}
function current_user(): array {
    global $pdo;
    $s=$pdo->prepare('SELECT id,full_name,username,role,status FROM users WHERE id=?');
    $s->execute([$_SESSION['user_id']]); return $s->fetch() ?: [];
}
function log_activity(string $action, string $description=''): void {
    global $pdo;
    if (!empty($_SESSION['user_id'])) {
        $s=$pdo->prepare('INSERT INTO activity_logs(user_id,action,description) VALUES(?,?,?)');
        $s->execute([$_SESSION['user_id'],$action,mb_substr($description,0,500)]);
    }
}
