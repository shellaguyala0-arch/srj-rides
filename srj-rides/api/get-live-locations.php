
<?php

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function locationResponse(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    locationResponse(405, [
        'success' => false,
        'message' => 'GET request required.'
    ]);
}

$bookingId = filter_input(
    INPUT_GET,
    'booking_id',
    FILTER_VALIDATE_INT
);

if (!$bookingId) {
    locationResponse(422, [
        'success' => false,
        'message' => 'Invalid booking ID.'
    ]);
}

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'];

try {
    $stmt = $pdo->prepare("
        SELECT id, student_id, driver_id, status
        FROM bookings
        WHERE id = ?
          AND (
              (student_id = ? AND ? = 'STUDENT')
              OR
              (driver_id = ? AND ? = 'DRIVER')
          )
        LIMIT 1
    ");

    $stmt->execute([
        $bookingId,
        $userId,
        $role,
        $userId,
        $role
    ]);

    $booking = $stmt->fetch();

    if (!$booking) {
        locationResponse(403, [
            'success' => false,
            'message' => 'You are not authorized to view this booking.'
        ]);
    }

    if (!in_array(
        $booking['status'],
        ['DRIVER_ASSIGNED', 'IN_PROGRESS'],
        true
    )) {
        locationResponse(409, [
            'success' => false,
            'message' => 'Location sharing is unavailable for this booking.'
        ]);
    }

    $stmt = $pdo->prepare("
        SELECT
            user_id,
            role,
            latitude,
            longitude,
            updated_at
        FROM booking_live_locations
        WHERE booking_id = ?
          AND user_id IN (?, ?)
    ");

    $stmt->execute([
        $bookingId,
        $booking['student_id'],
        $booking['driver_id']
    ]);

    $locations = $stmt->fetchAll();

    locationResponse(200, [
        'success' => true,
        'booking_status' => $booking['status'],
        'locations' => $locations
    ]);

} catch (Throwable $e) {
    error_log($e->getMessage());

    locationResponse(500, [
        'success' => false,
        'message' => 'Unable to retrieve live locations.'
    ]);
}
