
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['DRIVER']);

date_default_timezone_set('Asia/Manila');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    http_response_code(403);
    exit('Invalid request.');
}

$driverId = (int) $_SESSION['user_id'];

$bookingId = filter_var(
    $_POST['booking_id'] ?? null,
    FILTER_VALIDATE_INT
);

$response = $_POST['response'] ?? '';

if (
    !$bookingId ||
    !in_array($response, ['ACCEPT', 'DECLINE'], true)
) {
    exit('Invalid ride request.');
}

try {

    $pdo->beginTransaction();

    // Lock booking and retrieve the original student-proposed fare.
    $stmt = $pdo->prepare("
        SELECT
            id,
            student_id,
            status,
            estimated_fare
        FROM bookings
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch();

    if (!$booking || $booking['status'] !== 'AWAITING_DRIVER') {
        $pdo->rollBack();
        header('Location: ride-requests.php?result=unavailable');
        exit;
    }

    // Confirm driver is approved.
    $driverStmt = $pdo->prepare("
        SELECT id, is_available
        FROM driver_profiles
        WHERE user_id = ?
          AND approval_status = 'APPROVED'
        FOR UPDATE
    ");

    $driverStmt->execute([$driverId]);
    $driverProfile = $driverStmt->fetch();

    if (!$driverProfile) {
        $pdo->rollBack();
        header('Location: ride-requests.php?result=unavailable');
        exit;
    }

    // Process decline.
    if ($response === 'DECLINE') {

        $decline = $pdo->prepare("
            INSERT IGNORE INTO booking_driver_responses
                (booking_id, driver_id, response)
            VALUES (?, ?, 'DECLINED')
        ");

        $decline->execute([$bookingId, $driverId]);

        // Notify student.
        $notification = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message)
            VALUES (?, ?, ?)
        ");

        $notification->execute([
            $booking['student_id'],
            'Driver Declined',
            'A driver is unable to accept your ride request #' .
            $bookingId .
            '. Your request remains available to other drivers.'
        ]);

        // Record activity.
        $log = $pdo->prepare("
            INSERT INTO activity_logs (user_id, action, description)
            VALUES (?, ?, ?)
        ");

        $log->execute([
            $driverId,
            'RIDE_DECLINED',
            'Driver declined booking #' . $bookingId
        ]);

        $pdo->commit();

        header('Location: ride-requests.php?result=declined');
        exit;
    }

    // Confirm driver is available before accepting.
    if (!(int) $driverProfile['is_available']) {
        $pdo->rollBack();
        header('Location: ride-requests.php?result=unavailable');
        exit;
    }

    // Preserve the original student-proposed fare.
    // The driver cannot submit or modify the fare here.
    $proposedFare = (float) $booking['estimated_fare'];

    // Assign booking without changing estimated_fare.
    $update = $pdo->prepare("
        UPDATE bookings
        SET driver_id = ?,
            status = 'DRIVER_ASSIGNED'
        WHERE id = ?
          AND status = 'AWAITING_DRIVER'
    ");

    $update->execute([$driverId, $bookingId]);

    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        header('Location: ride-requests.php?result=unavailable');
        exit;
    }

    // Make driver unavailable.
    $availability = $pdo->prepare("
        UPDATE driver_profiles
        SET is_available = 0
        WHERE user_id = ?
    ");

    $availability->execute([$driverId]);

    // Create trip record.
    $trip = $pdo->prepare("
        INSERT INTO trips (booking_id, trip_status)
        VALUES (?, 'ACCEPTED')
    ");

    $trip->execute([$bookingId]);

    // Notify student with the accepted proposed fare.
    $notification = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message)
        VALUES (?, ?, ?)
    ");

    $notification->execute([
        $booking['student_id'],
        'Driver Assigned',
        'A driver has accepted your ride request #' .
        $bookingId .
        '. Your proposed fare of ₱' .
        number_format($proposedFare, 2) .
        ' has been accepted.'
    ]);

    // Record activity including the accepted fare.
    $log = $pdo->prepare("
        INSERT INTO activity_logs (user_id, action, description)
        VALUES (?, ?, ?)
    ");

    $log->execute([
        $driverId,
        'RIDE_ACCEPTED',
        'Driver accepted booking #' . $bookingId .
        ' with student-proposed fare of ₱' .
        number_format($proposedFare, 2)
    ]);

    $pdo->commit();

    header('Location: ride-requests.php?result=accepted');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit('Unable to process this ride request. Please try again.');
}
