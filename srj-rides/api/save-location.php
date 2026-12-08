
<?php

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function locationResponse(int $status, array $data): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| Request Method
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    locationResponse(405, [
        'success' => false,
        'message' => 'POST request required.'
    ]);
}

/*
|--------------------------------------------------------------------------
| Authentication and Role Validation
|--------------------------------------------------------------------------
*/

$userId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT
);

$role = $_SESSION['role'] ?? '';

if (
    !$userId ||
    !in_array($role, ['STUDENT', 'DRIVER'], true)
) {
    locationResponse(403, [
        'success' => false,
        'message' => 'You are not authorized to share location.'
    ]);
}

/*
|--------------------------------------------------------------------------
| CSRF Verification
|--------------------------------------------------------------------------
*/

if (!verify_csrf()) {
    locationResponse(403, [
        'success' => false,
        'message' => 'Invalid security token. Refresh the page.'
    ]);
}

/*
|--------------------------------------------------------------------------
| Validate Input
|--------------------------------------------------------------------------
*/

$bookingId = filter_var(
    $_POST['booking_id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

$latitude = filter_var(
    $_POST['latitude'] ?? null,
    FILTER_VALIDATE_FLOAT
);

$longitude = filter_var(
    $_POST['longitude'] ?? null,
    FILTER_VALIDATE_FLOAT
);

if (
    $bookingId === false ||
    $bookingId === null ||
    $latitude === false ||
    $latitude === null ||
    $longitude === false ||
    $longitude === null ||
    !is_finite((float) $latitude) ||
    !is_finite((float) $longitude) ||
    $latitude < -90 ||
    $latitude > 90 ||
    $longitude < -180 ||
    $longitude > 180
) {
    locationResponse(422, [
        'success' => false,
        'message' => 'Invalid booking or GPS coordinates.'
    ]);
}

try {

    /*
    |--------------------------------------------------------------------------
    | Verify Booking Ownership and Status
    |--------------------------------------------------------------------------
    */

    if ($role === 'STUDENT') {

        $stmt = $pdo->prepare("
            SELECT id
            FROM bookings
            WHERE id = ?
              AND student_id = ?
              AND status IN ('DRIVER_ASSIGNED', 'IN_PROGRESS')
            LIMIT 1
        ");

        $stmt->execute([
            $bookingId,
            $userId
        ]);

    } else {

        $stmt = $pdo->prepare("
            SELECT id
            FROM bookings
            WHERE id = ?
              AND driver_id = ?
              AND status IN ('DRIVER_ASSIGNED', 'IN_PROGRESS')
            LIMIT 1
        ");

        $stmt->execute([
            $bookingId,
            $userId
        ]);
    }

    if (!$stmt->fetch()) {
        locationResponse(403, [
            'success' => false,
            'message' => 'You are not authorized to share location for this booking.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Save or Update Live Location
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        INSERT INTO booking_live_locations
            (
                booking_id,
                user_id,
                role,
                latitude,
                longitude,
                updated_at
            )
        VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)

        ON DUPLICATE KEY UPDATE
            latitude = VALUES(latitude),
            longitude = VALUES(longitude),
            role = VALUES(role),
            updated_at = CURRENT_TIMESTAMP
    ");

    $stmt->execute([
        $bookingId,
        $userId,
        $role,
        (float) $latitude,
        (float) $longitude
    ]);

    locationResponse(200, [
        'success' => true,
        'message' => 'Location updated successfully.'
    ]);

} catch (Throwable $e) {

    error_log(
        'SRJ RIDE save-location error: ' . $e->getMessage()
    );

    locationResponse(500, [
        'success' => false,
        'message' => 'Unable to save location.'
    ]);
}
