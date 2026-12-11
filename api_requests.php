<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_login();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $me = current_user();
    if (!$me || ($me['status'] ?? '') !== 'active') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Session expired.']);
        exit;
    }

    $isAdmin = ($me['role'] ?? '') === 'admin';
    $q = trim($_GET['q'] ?? '');
    $status = $_GET['status'] ?? '';
    $validStatuses = ['pending','accepted','rejected','in_progress','completed','on_hold'];

    $statusFilter = in_array($status, $validStatuses, true) ? $status : '';
    $searchLike = $q !== '' ? "%$q%" : '';

    if ($isAdmin) {
        $statsSql = "SELECT
            COUNT(*) total,
            SUM(status='pending') pending,
            SUM(status='accepted') accepted,
            SUM(status='in_progress') progress,
            SUM(status='completed') completed,
            SUM(status='on_hold') hold,
            SUM(status='rejected') rejected
            FROM repair_requests";
        $statsWhere = [];
        $statsArgs = [];
        if ($statusFilter !== '') { $statsWhere[] = 'status=?'; $statsArgs[] = $statusFilter; }
        if ($statsWhere) $statsSql .= ' WHERE ' . implode(' AND ', $statsWhere);
        $statsStmt = $pdo->prepare($statsSql);
        $statsStmt->execute($statsArgs);

        $rowsSql = "SELECT r.id,r.client_id,r.gadget_type,r.brand,r.model,r.issue,r.status,r.created_at,r.updated_at,
                    u.full_name AS client_name
                    FROM repair_requests r
                    JOIN clients c ON c.id=r.client_id
                    JOIN users u ON u.id=c.user_id
                    WHERE 1=1";
        $rowsArgs = [];
        if ($q !== '') {
            $rowsSql .= " AND (CAST(r.id AS CHAR) LIKE ? OR r.gadget_type LIKE ? OR r.brand LIKE ? OR r.model LIKE ? OR r.issue LIKE ? OR u.full_name LIKE ?)";
            array_push($rowsArgs, $searchLike,$searchLike,$searchLike,$searchLike,$searchLike,$searchLike);
        }
        if ($statusFilter !== '') { $rowsSql .= ' AND r.status=?'; $rowsArgs[] = $statusFilter; }
        $rowsSql .= ' ORDER BY r.updated_at DESC, r.created_at DESC LIMIT 30';
        $rowsStmt = $pdo->prepare($rowsSql);
        $rowsStmt->execute($rowsArgs);
    } else {
        $statsSql = "SELECT
            COUNT(*) total,
            SUM(r.status='pending') pending,
            SUM(r.status='accepted') accepted,
            SUM(r.status='in_progress') progress,
            SUM(r.status='completed') completed,
            SUM(r.status='on_hold') hold,
            SUM(r.status='rejected') rejected
            FROM repair_requests r
            JOIN clients c ON c.id=r.client_id
            WHERE c.user_id=?";
        $statsArgs = [$me['id']];
        if ($statusFilter !== '') { $statsSql .= ' AND r.status=?'; $statsArgs[] = $statusFilter; }
        $statsStmt = $pdo->prepare($statsSql);
        $statsStmt->execute($statsArgs);

        $rowsSql = "SELECT r.id,r.client_id,r.gadget_type,r.brand,r.model,r.issue,r.status,r.created_at,r.updated_at,
                    u.full_name AS client_name
                    FROM repair_requests r
                    JOIN clients c ON c.id=r.client_id
                    JOIN users u ON u.id=c.user_id
                    WHERE c.user_id=?";
        $rowsArgs = [$me['id']];
        if ($q !== '') {
            $rowsSql .= " AND (CAST(r.id AS CHAR) LIKE ? OR r.gadget_type LIKE ? OR r.brand LIKE ? OR r.model LIKE ? OR r.issue LIKE ?)";
            array_push($rowsArgs, $searchLike,$searchLike,$searchLike,$searchLike,$searchLike);
        }
        if ($statusFilter !== '') { $rowsSql .= ' AND r.status=?'; $rowsArgs[] = $statusFilter; }
        $rowsSql .= ' ORDER BY r.updated_at DESC, r.created_at DESC LIMIT 30';
        $rowsStmt = $pdo->prepare($rowsSql);
        $rowsStmt->execute($rowsArgs);
    }

    $stats = $statsStmt->fetch() ?: [];
    $rows = $rowsStmt->fetchAll();

    $icons = [
        'Smartphone' => '📱',
        'Laptop' => '💻',
        'Tablet' => '📲',
        'Desktop PC' => '🖥️',
        'Smartwatch' => '⌚',
        'Other' => '🔧',
    ];

    $requests = array_map(function (array $row) use ($icons): array {
        $row['gadget_icon'] = $icons[$row['gadget_type']] ?? '🔧';
        $row['id_label'] = '#' . str_pad((string)$row['id'], 3, '0', STR_PAD_LEFT);
        $row['status_label'] = ucwords(str_replace('_', ' ', (string)$row['status']));
        $row['created_label'] = date('M d, Y g:i A', strtotime((string)$row['created_at']));
        $row['updated_label'] = date('M d, Y g:i A', strtotime((string)$row['updated_at']));
        return $row;
    }, $rows);

    echo json_encode([
        'success' => true,
        'role' => $isAdmin ? 'admin' : 'client',
        'server_time' => date('c'),
        'stats' => [
            'total' => (int)($stats['total'] ?? 0),
            'pending' => (int)($stats['pending'] ?? 0),
            'accepted' => (int)($stats['accepted'] ?? 0),
            'progress' => (int)($stats['progress'] ?? 0),
            'completed' => (int)($stats['completed'] ?? 0),
            'hold' => (int)($stats['hold'] ?? 0),
            'rejected' => (int)($stats['rejected'] ?? 0),
        ],
        'requests' => $requests,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Live data is temporarily unavailable.']);
}
