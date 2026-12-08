
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    http_response_code(403);
    exit('Invalid request or security token.');
}

$driverId = filter_var(
    $_POST['driver_id'] ?? null,
    FILTER_VALIDATE_INT
);

$decision = $_POST['decision'] ?? '';

if (
    !$driverId ||
    !in_array($decision, ['APPROVED', 'REJECTED'], true)
) {
    http_response_code(422);
    exit('Invalid driver information.');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT
            u.id,
            u.full_name,
            u.role,
            dp.approval_status
        FROM users u
        INNER JOIN driver_profiles dp ON dp.user_id = u.id
        WHERE u.id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$driverId]);
    $driver = $stmt->fetch();

    if (!$driver || $driver['role'] !== 'DRIVER') {
        throw new RuntimeException('Driver account not found.');
    }

    if ($driver['approval_status'] === 'APPROVED') {
        throw new RuntimeException('This driver is already approved.');
    }

    $accountStatus = $decision === 'APPROVED'
        ? 'ACTIVE'
        : 'REJECTED';

    $stmt = $pdo->prepare("
        UPDATE driver_profiles
        SET approval_status = ?,
            is_available = 0
        WHERE user_id = ?
    ");

    $stmt->execute([$decision, $driverId]);

    $stmt = $pdo->prepare("
        UPDATE users
        SET status = ?
        WHERE id = ?
          AND role = 'DRIVER'
    ");

    $stmt->execute([$accountStatus, $driverId]);

    $notificationTitle = $decision === 'APPROVED'
        ? 'Driver Application Approved'
        : 'Driver Application Rejected';

    $notificationMessage = $decision === 'APPROVED'
        ? 'Congratulations! Your SRJ RIDE driver account has been approved. You can now log in and access driver features.'
        : 'Your SRJ RIDE driver application has been rejected. Please contact the administrator for more information.';

    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message)
        VALUES (?, ?, ?)
    ");

    $stmt->execute([
        $driverId,
        $notificationTitle,
        $notificationMessage
    ]);

    $stmt = $pdo->prepare("
        INSERT INTO activity_logs (user_id, action, description)
        VALUES (?, ?, ?)
    ");

    $stmt->execute([
        $_SESSION['user_id'],
        'DRIVER_' . $decision,
        "Admin {$decision} driver application for {$driver['full_name']} (User ID: {$driverId})."
    ]);

    $pdo->commit();

    header('Location: drivers.php?updated=1');
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(400);
    exit('Unable to update the driver application. Please check the account and try again.');
}
