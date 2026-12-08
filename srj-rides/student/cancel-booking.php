<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    http_response_code(403);
    exit('Invalid request. Please refresh the page and try again.');
}

$studentId = (int) $_SESSION['user_id'];
$bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    $_SESSION['booking_message'] = 'Invalid booking.';
    header('Location: bookings.php');
    exit;
}

try {
    $pdo->beginTransaction();

    // Lock the booking while checking its current status.
    $stmt = $pdo->prepare("
        SELECT id, status
        FROM bookings
        WHERE id = ?
          AND student_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$bookingId, $studentId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        throw new RuntimeException('Booking not found.');
    }

    if ($booking['status'] !== 'AWAITING_DRIVER') {
        throw new RuntimeException(
            'This booking can no longer be cancelled because its status has changed.'
        );
    }

    // Cancel the booking.
    $stmt = $pdo->prepare("
        UPDATE bookings
        SET status = 'CANCELLED'
        WHERE id = ?
          AND student_id = ?
          AND status = 'AWAITING_DRIVER'
    ");

    $stmt->execute([$bookingId, $studentId]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'The booking could not be cancelled. Please refresh and try again.'
        );
    }

    // Record the cancellation in the activity log.
    $stmt = $pdo->prepare("
        INSERT INTO activity_logs
            (user_id, action, description, created_at)
        VALUES
            (?, ?, ?, NOW())
    ");

    $stmt->execute([
        $studentId,
        'BOOKING_CANCELLED',
        "Student cancelled booking #{$bookingId}."
    ]);

    // Notify active administrators.
    $stmt = $pdo->prepare("
        SELECT id
        FROM users
        WHERE role = 'ADMIN'
          AND status = 'ACTIVE'
    ");

    $stmt->execute();
    $admins = $stmt->fetchAll();

    $notificationStmt = $pdo->prepare("
        INSERT INTO notifications
            (user_id, title, message, is_read, created_at)
        VALUES
            (?, ?, ?, 0, NOW())
    ");

    foreach ($admins as $admin) {
        $notificationStmt->execute([
            $admin['id'],
            'Booking Cancelled',
            "A student cancelled booking #{$bookingId}."
        ]);
    }

    $pdo->commit();

    $_SESSION['booking_message'] =
        'Your booking has been cancelled successfully.';

} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['booking_message'] = $e->getMessage();

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Booking cancellation error: ' . $e->getMessage());

    $_SESSION['booking_message'] =
        'Something went wrong. Please try again.';
}

header('Location: booking-details.php?id=' . $bookingId);
exit;