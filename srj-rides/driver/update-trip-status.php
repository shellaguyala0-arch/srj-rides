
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

$nextStatus = $_POST['next_status'] ?? '';

$allowedTransitions = [
    'ACCEPTED' => 'TO_PICKUP',
    'TO_PICKUP' => 'DRIVER_ARRIVED',
    'DRIVER_ARRIVED' => 'ON_TRIP',
    'ON_TRIP' => 'DONE'
];

if (
    !$bookingId ||
    !in_array($nextStatus, $allowedTransitions, true)
) {
    http_response_code(422);
    exit('Invalid trip information.');
}

try {
    $pdo->beginTransaction();

    // Get and lock the assigned trip.
    $stmt = $pdo->prepare("
        SELECT
            t.id AS trip_id,
            t.trip_status,
            b.id AS booking_id,
            b.student_id
        FROM trips t
        INNER JOIN bookings b ON b.id = t.booking_id
        WHERE b.id = ?
          AND b.driver_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$bookingId, $driverId]);
    $trip = $stmt->fetch();

    if (!$trip) {
        throw new RuntimeException('Trip not found or unauthorized.');
    }

    $currentStatus = $trip['trip_status'];

    if (
        !isset($allowedTransitions[$currentStatus]) ||
        $allowedTransitions[$currentStatus] !== $nextStatus
    ) {
        throw new RuntimeException('Invalid trip status transition.');
    }

    // Update trip progression.
    $stmt = $pdo->prepare("
        UPDATE trips
        SET trip_status = ?,
            started_at = CASE
                WHEN ? = 'ON_TRIP' THEN CURRENT_TIMESTAMP
                ELSE started_at
            END,
            completed_at = CASE
                WHEN ? = 'DONE' THEN CURRENT_TIMESTAMP
                ELSE completed_at
            END
        WHERE id = ?
    ");

    $stmt->execute([
        $nextStatus,
        $nextStatus,
        $nextStatus,
        $trip['trip_id']
    ]);

    // Update booking and driver availability.
    if ($nextStatus === 'ON_TRIP') {

        $stmt = $pdo->prepare("
            UPDATE bookings
            SET status = 'IN_PROGRESS'
            WHERE id = ?
        ");

        $stmt->execute([$bookingId]);
    }

    if ($nextStatus === 'DONE') {

        $stmt = $pdo->prepare("
            UPDATE bookings
            SET status = 'COMPLETED'
            WHERE id = ?
        ");

        $stmt->execute([$bookingId]);

        $stmt = $pdo->prepare("
            UPDATE driver_profiles
            SET is_available = 1
            WHERE user_id = ?
              AND approval_status = 'APPROVED'
        ");

        $stmt->execute([$driverId]);
    }

    // Notify the student about the trip status.
    $notifications = [
        'TO_PICKUP' => [
            'Driver Is On The Way',
            'Your driver is now heading to your pickup location for booking #' .
            $bookingId . '.'
        ],

        'DRIVER_ARRIVED' => [
            'Driver Has Arrived',
            'Your driver has arrived at your pickup location for booking #' .
            $bookingId . '. Please proceed to meet your driver.'
        ],

        'ON_TRIP' => [
            'Your Trip Has Started',
            'Your ride for booking #' . $bookingId .
            ' is now in progress. Enjoy your trip!'
        ],

        'DONE' => [
            'Trip Completed',
            'Your trip for booking #' . $bookingId .
            ' has been successfully completed. Thank you for riding with SRJ RIDE!'
        ]
    ];

    [$notificationTitle, $notificationMessage] =
        $notifications[$nextStatus];

    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message)
        VALUES (?, ?, ?)
    ");

    $stmt->execute([
        $trip['student_id'],
        $notificationTitle,
        $notificationMessage
    ]);

    // Record activity.
    $stmt = $pdo->prepare("
        INSERT INTO activity_logs (user_id, action, description)
        VALUES (?, ?, ?)
    ");

    $stmt->execute([
        $driverId,
        'TRIP_STATUS_UPDATED',
        "Booking #{$bookingId} status changed from {$currentStatus} to {$nextStatus}."
    ]);

    $pdo->commit();

    header('Location: my-trips.php?updated=1');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(400);
    exit('Unable to update trip status. Please check the trip and try again.');
}
