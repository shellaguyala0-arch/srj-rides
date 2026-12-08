
<?php

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

date_default_timezone_set('Asia/Manila');

if (isset($_SESSION['user_id'])) {
    redirect_by_role();
}

$error = '';
$identifier = '';

/*
|--------------------------------------------------------------------------
| Login Processing
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {

        $error = 'Invalid request. Please refresh the page.';

    } else {

        $identifier = trim($_POST['identifier'] ?? '');
        $password = $_POST['password'] ?? '';

        if (
            $identifier === ''
            || $password === ''
            || !is_string($password)
        ) {

            $error = 'Please enter your email/phone and password.';

        } elseif (
            strlen($identifier) > 255
            || strlen($password) > 4096
        ) {

            $error = 'Invalid email/phone or password.';

        } else {

            try {

                /*
                |--------------------------------------------------------------------------
                | Find Account
                |--------------------------------------------------------------------------
                */

                $normalizedEmail = strtolower($identifier);

                $stmt = $pdo->prepare("
                    SELECT
                        id,
                        full_name,
                        email,
                        phone,
                        password,
                        role,
                        status
                    FROM users
                    WHERE email = ? OR phone = ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $normalizedEmail,
                    $identifier
                ]);

                $user = $stmt->fetch();

                /*
                |--------------------------------------------------------------------------
                | Verify Password
                |--------------------------------------------------------------------------
                */

                if (
                    !$user
                    || !password_verify(
                        $password,
                        $user['password']
                    )
                ) {

                    $error = 'Invalid email/phone or password.';

                } elseif (!in_array(
                    $user['role'],
                    ['STUDENT', 'DRIVER', 'ADMIN'],
                    true
                )) {

                    $error = 'Invalid account role.';

                } elseif ($user['status'] === 'PENDING') {

                    $error = 'Your account is awaiting coordinator approval.';

                } elseif ($user['status'] !== 'ACTIVE') {

                    $error = 'Your account is not active. Please contact the coordinator.';

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | Verify Driver Approval
                    |--------------------------------------------------------------------------
                    */

                    $driverApproved = true;

                    if ($user['role'] === 'DRIVER') {

                        $driverStmt = $pdo->prepare("
                            SELECT approval_status
                            FROM driver_profiles
                            WHERE user_id = ?
                            LIMIT 1
                        ");

                        $driverStmt->execute([
                            (int) $user['id']
                        ]);

                        $driver = $driverStmt->fetch();

                        if (
                            !$driver
                            || $driver['approval_status'] !== 'APPROVED'
                        ) {
                            $driverApproved = false;
                        }
                    }

                    if (!$driverApproved) {

                        $error = 'Your driver account has not been approved yet.';

                    } else {

                        /*
                        |--------------------------------------------------------------------------
                        | Successful Login
                        |--------------------------------------------------------------------------
                        */

                        session_regenerate_id(true);

                        // Clear old session authentication data.
                        $_SESSION = [];

                        // Create fresh authenticated session.
                        $_SESSION['user_id'] = (int) $user['id'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['role'] = $user['role'];

                        if ($user['role'] === 'DRIVER') {
                            $_SESSION['approval_status'] = 'APPROVED';
                        }

                        // Generate a fresh CSRF token.
                        $_SESSION['csrf_token'] = bin2hex(
                            random_bytes(32)
                        );

                        redirect_by_role();
                    }
                }

            } catch (PDOException $e) {

                error_log(
                    'SRJ RIDE login database error: '
                    . $e->getMessage()
                );

                $error = 'Unable to log in. Please try again.';

            } catch (Throwable $e) {

                error_log(
                    'SRJ RIDE login error: '
                    . $e->getMessage()
                );

                $error = 'Unable to log in. Please try again.';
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

    <title>Login | SRJ RIDE</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="auth-page">

<div class="auth-container">

    <a href="index.php" class="logo auth-logo">
        SRJ <span>RIDE</span>
    </a>

    <div class="auth-card">

        <div class="auth-heading">
            <h1>Welcome back!</h1>
            <p>Log in to continue your journey with SRJ RIDE.</p>
        </div>

        <?php if (isset($_GET['registered'])): ?>

            <?php if ($_GET['registered'] === 'student'): ?>

                <div class="alert alert-success">
                    Your student account has been created successfully.
                    You can now log in.
                </div>

            <?php elseif ($_GET['registered'] === 'driver'): ?>

                <div class="alert alert-success">
                    Your driver registration has been submitted.
                    Please wait for coordinator approval before logging in.
                </div>

            <?php endif; ?>

        <?php endif; ?>

        <?php if (isset($_GET['error']) && $_GET['error'] === 'driver_pending'): ?>

            <div class="alert alert-error">
                Your driver account has not been approved yet.
            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="alert alert-error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="form-group">

                <label for="identifier">
                    Email Address or Phone Number
                </label>

                <input
                    type="text"
                    id="identifier"
                    name="identifier"
                    placeholder="Enter your email or phone"
                    value="<?= e($identifier) ?>"
                    autocomplete="username"
                    maxlength="255"
                    required
                >

            </div>

            <div class="form-group">

                <label for="password">
                    Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    maxlength="4096"
                    required
                >

            </div>

            <button type="submit" class="auth-button">
                LOG IN
            </button>

        </form>

        <p class="auth-switch">
            Don't have an account?
            <a href="register.php">Create Account</a>
        </p>

    </div>

</div>

</body>
</html>
