
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT', 'DRIVER']);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = ?
      AND is_read = 0
");

$stmt->execute([$userId]);

echo json_encode([
    'success' => true,
    'unread_count' => (int) $stmt->fetchColumn()
]);
