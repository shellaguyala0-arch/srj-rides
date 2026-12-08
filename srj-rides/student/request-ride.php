
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT']);

date_default_timezone_set('Asia/Manila');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: book-ride.php');
    exit;
}

if (!verify_csrf()) {
    http_response_code(403);
    exit('Invalid request. Please refresh the page and try again.');
}

$studentId = (int) $_SESSION['user_id'];

$pickupLocation = trim($_POST['pickup_location'] ?? '');
$destination = trim($_POST['destination'] ?? '');
$pickupTimeInput = trim($_POST['pickup_time'] ?? '');

$estimatedFare = filter_var(
    $_POST['estimated_fare'] ?? null,
    FILTER_VALIDATE_FLOAT
);

$errors = [];

// Validate fare.
if (
    $estimatedFare === false ||
    $estimatedFare === null ||
    $estimatedFare < 1 ||
    $estimatedFare > 10000
) {
    $errors[] = 'Please enter a valid fare between ₱1 and ₱10,000.';
}

// Validate pickup location.
if ($pickupLocation === '' || strlen($pickupLocation) > 255) {
    $errors[] = 'Please enter a valid pickup location.';
}

// Validate destination.
if ($destination === '' || strlen($destination) > 255) {
    $errors[] = 'Please enter a valid destination.';
}

// Validate pickup date and time.
$pickupDateTime = DateTime::createFromFormat(
    '!Y-m-d\TH:i',
    $pickupTimeInput
);

$dateErrors = DateTime::getLastErrors();

if (
    !$pickupDateTime ||
    (
        $dateErrors !== false &&
        (
            $dateErrors['warning_count'] > 0 ||
            $dateErrors['error_count'] > 0
        )
    ) ||
    $pickupDateTime->format('Y-m-d\TH:i') !== $pickupTimeInput
) {
    $errors[] = 'Please select a valid pickup date and time.';
} elseif ($pickupDateTime->getTimestamp() <= time()) {
    $errors[] = 'Pickup date and time must be in the future.';
}

// Return to booking form if validation fails.
if (!empty($errors)) {
    $_SESSION['booking_errors'] = $errors;

    header('Location: book-ride.php');
    exit;
}

try {

    $pdo->beginTransaction();

    // Lock the student's account row to prevent duplicate active bookings.
    $lockStudent = $pdo->prepare("
        SELECT id
        FROM users
        WHERE id = ?
          AND role = 'STUDENT'
        FOR UPDATE
    ");

    $lockStudent->execute([$studentId]);

    if (!$lockStudent->fetch()) {
        throw new RuntimeException('Student account not found.');
    }

    // Check for an existing active booking.
    $checkBooking = $pdo->prepare("
        SELECT id, status
        FROM bookings
        WHERE student_id = ?
          AND status IN (
              'AWAITING_DRIVER',
              'DRIVER_ASSIGNED',
              'IN_PROGRESS'
          )
        ORDER BY created_at DESC
        LIMIT 1
    ");

    $checkBooking->execute([$studentId]);

    $existingBooking = $checkBooking->fetch();

    if ($existingBooking) {
        throw new RuntimeException(
            'You already have an active booking (#' .
            $existingBooking['id'] .
            '). Please complete or cancel it before requesting another ride.'
        );
    }

    // Create the new booking.
    $stmt = $pdo->prepare("
        INSERT INTO bookings (
            student_id,
            pickup_location,
            destination,
            pickup_time,
            estimated_fare,
            status
        ) VALUES (?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $studentId,
        $pickupLocation,
        $destination,
        $pickupDateTime->format('Y-m-d H:i:s'),
        $estimatedFare,
        'AWAITING_DRIVER'
    ]);

    $bookingId = (int) $pdo->lastInsertId();

    // Record the booking activity.
    $log = $pdo->prepare("
        INSERT INTO activity_logs (
            user_id,
            action,
            description
        ) VALUES (?, ?, ?)
    ");

    $log->execute([
        $studentId,
        'RIDE_REQUESTED',
        'Student created booking #' . $bookingId
    ]);

    // Notify all approved drivers about the new ride request.
    $driverQuery = $pdo->prepare("
        SELECT user_id
        FROM driver_profiles
        WHERE approval_status = 'APPROVED'
    ");

    $driverQuery->execute();
    $approvedDrivers = $driverQuery->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($approvedDrivers)) {

        $notification = $pdo->prepare("
            INSERT INTO notifications (
                user_id,
                title,
                message
            ) VALUES (?, ?, ?)
        ");

        foreach ($approvedDrivers as $driverUserId) {
            $notification->execute([
                $driverUserId,
                'New Ride Request',
                'A student has posted a new ride request (#' .
                $bookingId . '). Open Ride Requests to view the details.'
            ]);
        }
    }

    $pdo->commit();

    header('Location: bookings.php?success=1');
    exit;

} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['booking_errors'] = [$e->getMessage()];

    header('Location: book-ride.php');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Ride booking error: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to submit your ride request. Please try again.');
}
