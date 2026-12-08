<?php

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../config/database.php';

function auth_require_role(array $allowedRoles): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ../login.php');
        exit;
    }

    $stmt = $GLOBALS['pdo']->prepare("
        SELECT
            u.id,
            u.full_name,
            u.email,
            u.role,
            u.status,
            dp.approval_status
        FROM users u
        LEFT JOIN driver_profiles dp ON dp.user_id = u.id
        WHERE u.id = ?
        LIMIT 1
    ");

    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'ACTIVE') {
        $_SESSION = [];
        session_destroy();

        header('Location: ../login.php');
        exit;
    }

    if (!in_array($user['role'], $allowedRoles, true)) {
        redirect_by_role();
    }

    if (
        $user['role'] === 'DRIVER' &&
        $user['approval_status'] !== 'APPROVED'
    ) {
        $_SESSION = [];
        session_destroy();

        header('Location: ../login.php?error=driver_pending');
        exit;
    }

    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'];
}
