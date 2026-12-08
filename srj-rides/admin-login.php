
<?php

require_once __DIR__ . "/includes/functions.php";
require_once __DIR__ . "/config/database.php";

if (isset($_SESSION['user_id'])) {
    redirect_by_role();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {

        $identifier = trim($_POST['identifier'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($identifier === '' || $password === '') {
            $error = "Please enter your email/phone and password.";
        } else {

            $stmt = $pdo->prepare("
                SELECT id, full_name, email, phone, password, role, status
                FROM users
                WHERE (email = ? OR phone = ?)
                AND role = 'ADMIN'
                LIMIT 1
            ");

            $stmt->execute([
                strtolower($identifier),
                $identifier
            ]);

            $admin = $stmt->fetch();

            if (!$admin || !password_verify($password, $admin['password'])) {
                $error = "Invalid administrator credentials.";
            } elseif ($admin['status'] !== 'ACTIVE') {
                $error = "This administrator account is not active.";
            } else {

                session_regenerate_id(true);

                $_SESSION['user_id'] = $admin['id'];
                $_SESSION['full_name'] = $admin['full_name'];
                $_SESSION['email'] = $admin['email'];
                $_SESSION['role'] = 'ADMIN';

                unset($_SESSION['csrf_token']);

                header("Location: admin/dashboard.php");
                exit;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | SRJ RIDE</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="auth-page">
    <div class="auth-container">

        <div class="auth-logo">
            <h1>SRJ RIDE</h1>
            <p>ADMINISTRATOR PORTAL</p>
        </div>

        <div class="auth-card">

            <div class="auth-heading">
                <h2>Admin Login</h2>
                <p>Sign in to manage SRJ RIDE.</p>
            </div>

            <?php if ($error): ?>
                <div class="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="admin-login.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <div class="form-group">
                    <label>Email Address or Phone Number</label>
                    <input
                        type="text"
                        name="identifier"
                        placeholder="Enter admin email or phone"
                        value="<?= e($_POST['identifier'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <input
                        type="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                    >
                </div>

                <button type="submit" class="auth-button">
                    Login as Admin
                </button>

            </form>

            <div class="auth-switch">
                <a href="login.php">Student / Driver Login</a>
                <br><br>
                <a href="index.php">Back to Home</a>
            </div>

        </div>
    </div>
</div>

</body>
</html>