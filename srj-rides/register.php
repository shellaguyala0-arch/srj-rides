
<?php

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

date_default_timezone_set('Asia/Manila');

if (isset($_SESSION['user_id'])) {
    redirect_by_role();
}

$errors = [];

$fullName = '';
$email = '';
$phone = '';
$role = 'STUDENT';
$plateNumber = '';
$vehicleType = 'Tricycle';

/*
|--------------------------------------------------------------------------
| Safely Retrieve POST Values
|--------------------------------------------------------------------------
*/

function registrationPostString(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? $value : '';
}

/*
|--------------------------------------------------------------------------
| Registration Processing
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {

        $errors[] = 'Invalid request. Please refresh the page and try again.';

    } else {

        $fullName = trim(registrationPostString('full_name'));
        $email = strtolower(trim(registrationPostString('email')));
        $phone = trim(registrationPostString('phone'));

        $password = registrationPostString('password');
        $confirmPassword = registrationPostString('confirm_password');

        $role = registrationPostString('role');

        $plateNumber = strtoupper(
            trim(registrationPostString('plate_number'))
        );

        $vehicleType = trim(
            registrationPostString('vehicle_type')
        );

        /*
        |--------------------------------------------------------------------------
        | Full Name Validation
        |--------------------------------------------------------------------------
        */

        if (
            strlen($fullName) < 2
            || strlen($fullName) > 150
            || preg_match('/[\x00-\x1F\x7F]/', $fullName)
        ) {
            $errors[] = 'Please enter a valid complete name.';
        }

        /*
        |--------------------------------------------------------------------------
        | Email Validation
        |--------------------------------------------------------------------------
        */

        if (
            strlen($email) > 191
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $errors[] = 'Please enter a valid email address.';
        }

        /*
        |--------------------------------------------------------------------------
        | Phone Validation
        |--------------------------------------------------------------------------
        */

        if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            $errors[] = 'Please enter a valid phone number.';
        }

        /*
        |--------------------------------------------------------------------------
        | Password Validation
        |--------------------------------------------------------------------------
        */

        if (
            strlen($password) < 8
            || strlen($password) > 72
        ) {
            $errors[] = 'Password must be 8 to 72 characters long.';
        }

        if ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }

        /*
        |--------------------------------------------------------------------------
        | Role Validation
        |--------------------------------------------------------------------------
        | Public registration only allows STUDENT and DRIVER.
        | ADMIN accounts must be created through the admin setup process.
        */

        if (!in_array($role, ['STUDENT', 'DRIVER'], true)) {
            $errors[] = 'Invalid account type. Only Student and Driver registration is allowed.';
        }

        /*
        |--------------------------------------------------------------------------
        | Driver Information Validation
        |--------------------------------------------------------------------------
        */

        if ($role === 'DRIVER') {

            if (
                $plateNumber === ''
                || strlen($plateNumber) > 30
                || preg_match('/[\x00-\x1F\x7F]/', $plateNumber)
            ) {
                $errors[] = 'Please enter a valid vehicle plate number.';
            }

            $allowedVehicleTypes = [
                'Tricycle',
                'Motorcycle',
                'Other'
            ];

            if (!in_array(
                $vehicleType,
                $allowedVehicleTypes,
                true
            )) {
                $errors[] = 'Please select a valid vehicle type.';
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Save Registration
        |--------------------------------------------------------------------------
        */

        if (empty($errors)) {

            try {

                $pdo->beginTransaction();

                /*
                |--------------------------------------------------------------------------
                | Check Duplicate Email and Phone
                |--------------------------------------------------------------------------
                */

                $duplicateStmt = $pdo->prepare("
                    SELECT
                        id,
                        email,
                        phone
                    FROM users
                    WHERE email = ?
                       OR phone = ?
                    LIMIT 1
                ");

                $duplicateStmt->execute([
                    $email,
                    $phone
                ]);

                $duplicate = $duplicateStmt->fetch();

                if ($duplicate) {

                    if (strcasecmp($duplicate['email'], $email) === 0) {
                        $errors[] = 'This email address is already registered.';
                    }

                    if ($duplicate['phone'] === $phone) {
                        $errors[] = 'This phone number is already registered.';
                    }

                    $pdo->rollBack();

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | Check Duplicate Driver Plate Number
                    |--------------------------------------------------------------------------
                    */

                    if ($role === 'DRIVER') {

                        $plateStmt = $pdo->prepare("
                            SELECT id
                            FROM driver_profiles
                            WHERE plate_number = ?
                            LIMIT 1
                        ");

                        $plateStmt->execute([
                            $plateNumber
                        ]);

                        if ($plateStmt->fetch()) {
                            $errors[] = 'This vehicle plate number is already registered.';
                        }
                    }

                    if (!empty($errors)) {

                        $pdo->rollBack();

                    } else {

                        /*
                        |--------------------------------------------------------------------------
                        | Hash Password
                        |--------------------------------------------------------------------------
                        */

                        $hashedPassword = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        if ($hashedPassword === false) {
                            throw new RuntimeException(
                                'Password hashing failed.'
                            );
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | Determine Account Status
                        |--------------------------------------------------------------------------
                        */

                        $status = $role === 'STUDENT'
                            ? 'ACTIVE'
                            : 'PENDING';

                        /*
                        |--------------------------------------------------------------------------
                        | Insert User Account
                        |--------------------------------------------------------------------------
                        */

                        $stmt = $pdo->prepare("
                            INSERT INTO users (
                                full_name,
                                email,
                                phone,
                                password,
                                role,
                                status
                            )
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");

                        $stmt->execute([
                            $fullName,
                            $email,
                            $phone,
                            $hashedPassword,
                            $role,
                            $status
                        ]);

                        $userId = (int) $pdo->lastInsertId();

                        /*
                        |--------------------------------------------------------------------------
                        | Create Role Profile
                        |--------------------------------------------------------------------------
                        */

                        if ($role === 'STUDENT') {

                            $profileStmt = $pdo->prepare("
                                INSERT INTO student_profiles (
                                    user_id
                                )
                                VALUES (?)
                            ");

                            $profileStmt->execute([
                                $userId
                            ]);

                        } else {

                            $profileStmt = $pdo->prepare("
                                INSERT INTO driver_profiles (
                                    user_id,
                                    plate_number,
                                    vehicle_type,
                                    is_available,
                                    approval_status
                                )
                                VALUES (?, ?, ?, 0, 'PENDING')
                            ");

                            $profileStmt->execute([
                                $userId,
                                $plateNumber,
                                $vehicleType
                            ]);
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | Commit Registration
                        |--------------------------------------------------------------------------
                        */

                        $pdo->commit();

                        /*
                        |--------------------------------------------------------------------------
                        | Redirect to Login
                        |--------------------------------------------------------------------------
                        */

                        header(
                            'Location: login.php?registered='
                            . strtolower($role)
                        );

                        exit;
                    }
                }

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if ($e->getCode() === '23000') {

                    $errors[] =
                        'Email, phone number, or vehicle plate number is already registered.';

                } else {

                    error_log(
                        'SRJ RIDE registration database error: '
                        . $e->getMessage()
                    );

                    $errors[] =
                        'Registration failed. Please try again.';
                }

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'SRJ RIDE registration error: '
                    . $e->getMessage()
                );

                $errors[] =
                    'Registration failed. Please try again.';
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

    <title>Create Account | SRJ RIDE</title>

    <link rel="stylesheet" href="assets/css/style.css">

</head>

<body class="auth-page">

<div class="auth-container">

    <a href="index.php" class="logo auth-logo">
        SRJ <span>RIDE</span>
    </a>

    <div class="auth-card">

        <div class="auth-heading">
            <h1>Create your account</h1>
            <p>Join SRJ RIDE and make your journey easier.</p>
        </div>

        <?php if (!empty($errors)): ?>

            <div class="alert alert-error">

                <?php foreach ($errors as $error): ?>

                    <p><?= e($error) ?></p>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <form method="POST" action="register.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <!-- Account Type -->

            <div class="form-group">

                <label for="role">Register as</label>

                <select
                    name="role"
                    id="role"
                    required
                >

                    <option
                        value="STUDENT"
                        <?= $role === 'STUDENT' ? 'selected' : '' ?>
                    >
                        Student
                    </option>

                    <option
                        value="DRIVER"
                        <?= $role === 'DRIVER' ? 'selected' : '' ?>
                    >
                        Driver
                    </option>

                </select>

            </div>

            <!-- Full Name -->

            <div class="form-group">

                <label for="full_name">Full Name</label>

                <input
                    type="text"
                    name="full_name"
                    id="full_name"
                    placeholder="Enter your full name"
                    maxlength="150"
                    value="<?= e($fullName) ?>"
                    autocomplete="name"
                    required
                >

            </div>

            <!-- Email -->

            <div class="form-group">

                <label for="email">Email Address</label>

                <input
                    type="email"
                    name="email"
                    id="email"
                    placeholder="Enter your email"
                    maxlength="191"
                    value="<?= e($email) ?>"
                    autocomplete="email"
                    required
                >

            </div>

            <!-- Phone -->

            <div class="form-group">

                <label for="phone">Phone Number</label>

                <input
                    type="tel"
                    name="phone"
                    id="phone"
                    placeholder="Enter your phone number"
                    maxlength="20"
                    value="<?= e($phone) ?>"
                    autocomplete="tel"
                    required
                >

            </div>

            <!-- Driver Fields -->

            <div
                id="driver-fields"
                class="<?= $role === 'DRIVER' ? '' : 'hidden' ?>"
            >

                <div class="form-group">

                    <label for="plate_number">
                        Vehicle Plate Number
                    </label>

                    <input
                        type="text"
                        name="plate_number"
                        id="plate_number"
                        placeholder="Enter plate number"
                        maxlength="30"
                        value="<?= e($plateNumber) ?>"
                    >

                </div>

                <div class="form-group">

                    <label for="vehicle_type">
                        Vehicle Type
                    </label>

                    <select
                        name="vehicle_type"
                        id="vehicle_type"
                    >

                        <option
                            value="Tricycle"
                            <?= $vehicleType === 'Tricycle' ? 'selected' : '' ?>
                        >
                            Tricycle
                        </option>

                        <option
                            value="Motorcycle"
                            <?= $vehicleType === 'Motorcycle' ? 'selected' : '' ?>
                        >
                            Motorcycle
                        </option>

                        <option
                            value="Other"
                            <?= $vehicleType === 'Other' ? 'selected' : '' ?>
                        >
                            Other
                        </option>

                    </select>

                </div>

                <p class="form-hint">
                    Driver accounts require coordinator approval.
                </p>

            </div>

            <!-- Password -->

            <div class="form-group">

                <label for="password">Password</label>

                <input
                    type="password"
                    name="password"
                    id="password"
                    placeholder="Create a password"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >

            </div>

            <!-- Confirm Password -->

            <div class="form-group">

                <label for="confirm_password">
                    Confirm Password
                </label>

                <input
                    type="password"
                    name="confirm_password"
                    id="confirm_password"
                    placeholder="Confirm your password"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >

            </div>

            <button type="submit" class="auth-button">
                CREATE ACCOUNT
            </button>

        </form>

        <p class="auth-switch">
            Already have an account?
            <a href="login.php">Log In</a>
        </p>

    </div>

</div>

<script src="assets/js/app.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const roleSelect = document.getElementById('role');
    const driverFields = document.getElementById('driver-fields');

    const plateNumber = document.getElementById('plate_number');
    const vehicleType = document.getElementById('vehicle_type');

    function updateRegistrationFields() {

        const isDriver = roleSelect.value === 'DRIVER';

        driverFields.classList.toggle('hidden', !isDriver);

        plateNumber.required = isDriver;
        vehicleType.required = isDriver;

        plateNumber.disabled = !isDriver;
        vehicleType.disabled = !isDriver;
    }

    roleSelect.addEventListener('change', updateRegistrationFields);

    updateRegistrationFields();

});
</script>

</body>
</html>
