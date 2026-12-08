
<?php

$bookingId = filter_input(
    INPUT_GET,
    'booking_id',
    FILTER_VALIDATE_INT
);

if (!$bookingId || $bookingId < 1) {
    http_response_code(400);
    exit('Invalid booking ID.');
}

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'];

$stmt = $pdo->prepare("
    SELECT
        b.id,
        b.student_id,
        b.driver_id,
        b.pickup_location,
        b.destination,
        b.pickup_latitude,
        b.pickup_longitude,
        b.destination_latitude,
        b.destination_longitude,
        b.status,
        student.full_name AS student_name,
        driver.full_name AS driver_name
    FROM bookings b
    INNER JOIN users student ON student.id = b.student_id
    LEFT JOIN users driver ON driver.id = b.driver_id
    WHERE b.id = ?
      AND (
          (b.student_id = ? AND ? = 'STUDENT')
          OR
          (b.driver_id = ? AND ? = 'DRIVER')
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
    http_response_code(403);
    exit('You are not authorized to view this booking.');
}

if (!in_array(
    $booking['status'],
    ['DRIVER_ASSIGNED', 'IN_PROGRESS'],
    true
)) {
    exit('Live location sharing is not available for this booking.');
}

$otherPerson = $role === 'STUDENT'
    ? ($booking['driver_name'] ?? 'Assigned driver')
    : $booking['student_name'];

$pickupLatitude = $booking['pickup_latitude'];
$pickupLongitude = $booking['pickup_longitude'];

$destinationLatitude = $booking['destination_latitude'];
$destinationLongitude = $booking['destination_longitude'];

function validMapCoordinate($latitude, $longitude): bool
{
    if (
        $latitude === null ||
        $longitude === null ||
        $latitude === '' ||
        $longitude === ''
    ) {
        return false;
    }

    if (!is_numeric($latitude) || !is_numeric($longitude)) {
        return false;
    }

    $latitude = (float) $latitude;
    $longitude = (float) $longitude;

    return $latitude >= -90 &&
        $latitude <= 90 &&
        $longitude >= -180 &&
        $longitude <= 180;
}

$hasPickupCoordinates = validMapCoordinate(
    $pickupLatitude,
    $pickupLongitude
);

$hasDestinationCoordinates = validMapCoordinate(
    $destinationLatitude,
    $destinationLongitude
);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Live Location | SRJ RIDE</title>

    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    >

    <style>
        body {
            margin: 0;
            padding: 20px;
            background: #f3f6fa;
            color: #172b4d;
            font-family: Arial, sans-serif;
        }

        .location-container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .location-card {
            background: white;
            padding: 22px;
            border-radius: 14px;
            box-shadow: 0 3px 15px rgba(0,0,0,.07);
        }

        .location-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .location-header h2 {
            margin: 0;
            color: #075374;
        }

        .booking-info {
            margin: 18px 0;
            line-height: 1.8;
        }

        #liveMap {
            width: 100%;
            height: 480px;
            border-radius: 12px;
            z-index: 1;
        }

        .map-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            margin-top: 14px;
            font-size: 13px;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .legend-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
        }

        .pickup-dot {
            background: #16a34a;
        }

        .destination-dot {
            background: #dc2626;
        }

        .live-dot {
            background: #075374;
        }

        .location-status {
            margin-top: 15px;
            padding: 12px;
            background: #eef5f9;
            border-radius: 8px;
            font-size: 14px;
            line-height: 1.6;
        }

        .back-link {
            display: inline-block;
            margin-top: 18px;
            color: #075374;
            text-decoration: none;
            font-weight: bold;
        }

        @media (max-width: 600px) {
            body {
                padding: 10px;
            }

            .location-card {
                padding: 15px;
            }

            #liveMap {
                height: 380px;
            }
        }
    </style>
</head>

<body>

<div class="location-container">
    <div class="location-card">

        <div class="location-header">
            <h2>SRJ RIDE Live Tracking</h2>
            <strong>Booking #<?= e($booking['id']) ?></strong>
        </div>

        <div class="booking-info">
            <div>
                <strong>Pickup:</strong>
                <?= e($booking['pickup_location']) ?>
            </div>

            <div>
                <strong>Destination:</strong>
                <?= e($booking['destination']) ?>
            </div>

            <div>
                <strong><?= $role === 'STUDENT' ? 'Driver' : 'Student' ?>:</strong>
                <?= e($otherPerson) ?>
            </div>
        </div>

        <div id="liveMap"></div>

        <div class="map-legend">
            <div class="legend-item">
                <span class="legend-dot pickup-dot"></span>
                Pickup Location
            </div>

            <div class="legend-item">
                <span class="legend-dot destination-dot"></span>
                Destination
            </div>

            <div class="legend-item">
                <span class="legend-dot live-dot"></span>
                Live GPS Location
            </div>
        </div>

        <div
            class="location-status"
            id="locationStatus"
            role="status"
        >
            Preparing GPS location sharing...
        </div>

        <a
            class="back-link"
            href="<?= $role === 'STUDENT' ? '../student/bookings.php' : '../driver/dashboard.php' ?>"
        >
            &larr; Back
        </a>

    </div>
</div>

<div
    id="liveLocationConfig"
    data-booking-id="<?= (int) $booking['id'] ?>"
    data-role="<?= e($role) ?>"
    data-csrf="<?= e(csrf_token()) ?>"
    data-pickup-lat="<?= $hasPickupCoordinates ? e($pickupLatitude) : '' ?>"
    data-pickup-lng="<?= $hasPickupCoordinates ? e($pickupLongitude) : '' ?>"
    data-destination-lat="<?= $hasDestinationCoordinates ? e($destinationLatitude) : '' ?>"
    data-destination-lng="<?= $hasDestinationCoordinates ? e($destinationLongitude) : '' ?>"
></div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="../assets/js/live-location.js"></script>

</body>
</html>
