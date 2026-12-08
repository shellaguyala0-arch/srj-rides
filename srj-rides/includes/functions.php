
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/'
    ]);

    session_start();
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        );
}

function redirect_by_role(): void
{
    $role = $_SESSION['role'] ?? '';

    switch ($role) {
        case 'STUDENT':
            header('Location: student/dashboard.php');
            exit;

        case 'DRIVER':
            header('Location: driver/dashboard.php');
            exit;

        case 'ADMIN':
            header('Location: admin/dashboard.php');
            exit;

        default:
            header('Location: login.php');
            exit;
    }
}
