<?php
/** Mark a notification read for its authenticated recipient. */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/permissions.php';

$user = current_user();
if (!$user || !in_array($user['role'], ['dean', 'instructor'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

verify_csrf();
$notification_id = (int)($_POST['notification_id'] ?? 0);
if ($notification_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid notification.']);
    exit;
}

$pdo = db_connect();
$stmt = $pdo->prepare(
    'UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND recipient_user_id = ?'
);
$stmt->execute([$notification_id, (int)$user['user_id']]);

echo json_encode(['success' => true]);
