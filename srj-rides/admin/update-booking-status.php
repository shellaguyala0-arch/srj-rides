
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

date_default_timezone_set('Asia/Manila');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    http_response_code(403);
    exit('Invalid request or security token.');
}

$bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';

if (!$bookingId || $bookingId < 1 || $action !== 'cancel') {
    http_response_code(400);
    exit('Invalid booking request.');
}

$adminId = (int) $_SESSION['user_id'];

try {
    $pdo->beginTransaction();

    $bookingStmt = $pdo->prepare("
        SELECT id, student_id, status
        FROM bookings
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $bookingStmt->execute([$bookingId]);
    $booking = $bookingStmt->fetch();

    if (!$booking) {
        throw new RuntimeException('Booking not found.');
    }

    if ($booking['status'] !== 'AWAITING_DRIVER') {
        throw new RuntimeException(
            'Only bookings waiting for a driver can be cancelled by an administrator.'
        );
    }

    $updateStmt = $pdo->prepare("
        UPDATE bookings
        SET status = 'CANCELLED',
            updated_at = NOW()
        WHERE id = ?
          AND status = 'AWAITING_DRIVER'
    ");

    $updateStmt->execute([$bookingId]);

    if ($updateStmt->rowCount() !== 1) {
        throw new RuntimeException(
            'The booking could not be cancelled. Please refresh and try again.'
        );
    }

    $logStmt = $pdo->prepare("
        INSERT INTO activity_logs (
            user_id,
            action,
            description,
            created_at
        ) VALUES (?, ?, ?, NOW())
    ");

    $logStmt->execute([
        $adminId,
        'BOOKING_CANCELLED_BY_ADMIN',
        'Administrator cancelled booking #' . $bookingId .
        ' before a driver was assigned.'
    ]);

    $notificationStmt = $pdo->prepare("
        INSERT INTO notifications (
            user_id,
            title,
            message,
            created_at
        ) VALUES (?, ?, ?, NOW())
    ");

    $notificationStmt->execute([
        (int) $booking['student_id'],
        'Booking Cancelled',
        'Your booking #' . $bookingId .
        ' was cancelled by an administrator.'
    ]);

    $pdo->commit();

    $_SESSION['booking_message'] =
        'Booking #' . $bookingId . ' was successfully cancelled.';

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Admin booking cancellation error: ' . $e->getMessage());

    $_SESSION['booking_message'] = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Unable to cancel the booking. Please try again.';
}

header('Location: booking-details.php?id=' . $bookingId);
exit;
