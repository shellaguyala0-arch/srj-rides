
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['DRIVER']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    http_response_code(403);
    exit('Invalid request.');
}

$available = $_POST['available'] ?? '';

if (!in_array($available, ['0', '1'], true)) {
    exit('Invalid availability setting.');
}

$stmt = $pdo->prepare("
    UPDATE driver_profiles
    SET is_available = ?
    WHERE user_id = ?
      AND approval_status = 'APPROVED'
");

$stmt->execute([
    (int) $available,
    $_SESSION['user_id']
]);

header('Location: ride-requests.php');
exit;
