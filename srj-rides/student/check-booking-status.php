
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT']);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$studentId = (int) $_SESSION['user_id'];

$bookingId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$bookingId || $bookingId < 1) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid booking ID.'
    ]);

    exit;
}

$stmt = $pdo->prepare("
    SELECT
        b.id,
        b.status,
        b.driver_id,
        d.full_name AS driver_name,
        d.phone AS driver_phone,
        dp.plate_number,
        dp.vehicle_type,
        t.trip_status
    FROM bookings b
    LEFT JOIN users d ON d.id = b.driver_id
    LEFT JOIN driver_profiles dp ON dp.user_id = d.id
    LEFT JOIN trips t ON t.booking_id = b.id
    WHERE b.id = ?
      AND b.student_id = ?
    LIMIT 1
");

$stmt->execute([$bookingId, $studentId]);
$booking = $stmt->fetch();

if (!$booking) {
    http_response_code(404);

    echo json_encode([
        'success' => false,
        'message' => 'Booking not found.'
    ]);

    exit;
}

// Convert trip status into a readable label.
$statusLabels = [
    'ACCEPTED' => 'Ride Accepted',
    'TO_PICKUP' => 'Driver is on the way',
    'DRIVER_ARRIVED' => 'Driver has arrived',
    'ON_TRIP' => 'Your trip has started',
    'DONE' => 'Trip completed'
];

$tripStatus = $booking['trip_status'];

$statusLabel = $statusLabels[$tripStatus]
    ?? 'Waiting for driver';

// Determine whether the driver has arrived.
$driverArrived = $tripStatus === 'DRIVER_ARRIVED';

echo json_encode([
    'success' => true,

    'booking_id' => (int) $booking['id'],
    'status' => $booking['status'],

    'driver_id' => $booking['driver_id'],
    'driver_name' => $booking['driver_name'],
    'driver_phone' => $booking['driver_phone'],

    'vehicle_type' => $booking['vehicle_type'],
    'plate_number' => $booking['plate_number'],

    'trip_status' => $tripStatus,
    'trip_status_label' => $statusLabel,

    'driver_arrived' => $driverArrived
]);
