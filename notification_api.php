<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_login();
$me = current_user();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        if (!hash_equals($_SESSION['csrf'] ?? '', (string)($body['csrf'] ?? ''))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid security token.']);
            exit;
        }
        $notificationId = filter_var($body['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$notificationId || $notificationId < 1) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Choose a notification to mark as read.']);
            exit;
        }
        // Mark only the notification the user actually opened; never bulk-mark.
        $mark = $pdo->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=? AND is_read=0');
        $mark->execute([$notificationId, (int)$me['id']]);
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
        exit;
    }

    $count = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
    $count->execute([(int)$me['id']]);
    $stmt = $pdo->prepare('SELECT id, repair_request_id, title, message, is_read, created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC, id DESC LIMIT 10');
    $stmt->execute([(int)$me['id']]);
    $items = $stmt->fetchAll();
    foreach ($items as &$item) {
        $item['id'] = (int)$item['id'];
        $item['repair_request_id'] = $item['repair_request_id'] === null ? null : (int)$item['repair_request_id'];
        $item['is_read'] = (bool)$item['is_read'];
        $item['time_label'] = date('M j, Y · g:i A', strtotime($item['created_at']));
        $item['url'] = $item['repair_request_id'] ? 'repair_details.php?id=' . $item['repair_request_id'] : 'notifications.php';
    }
    unset($item);
    echo json_encode(['success'=>true, 'unread'=>(int)$count->fetchColumn(), 'notifications'=>$items, 'csrf'=>csrf_token()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success'=>false, 'error'=>'Unable to load notifications.']);
}
