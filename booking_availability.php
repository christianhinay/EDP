<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_login();
date_default_timezone_set('Asia/Manila');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$date = trim($_GET['date'] ?? '');
$time = trim($_GET['time'] ?? '');
if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date) || !preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d$/', $time)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'available' => false, 'error' => 'Enter a valid date and time.']);
    exit;
}
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM repair_requests WHERE service_date=? AND service_time=? AND schedule_status='confirmed'");
    $stmt->execute([$date, $time . ':00']);
    $available = (int)$stmt->fetchColumn() === 0;
    echo json_encode(['success' => true, 'available' => $available]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'available' => false, 'error' => 'Unable to check appointment availability.']);
}
