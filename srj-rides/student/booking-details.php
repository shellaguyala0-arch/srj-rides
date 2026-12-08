
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT']);

date_default_timezone_set('Asia/Manila');

$studentId = (int) $_SESSION['user_id'];

$bookingMessage = $_SESSION['booking_message'] ?? '';
unset($_SESSION['booking_message']);

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    header('Location: bookings.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        b.*,
        d.full_name AS driver_name,
        d.phone AS driver_phone,
        dp.plate_number,
        dp.vehicle_type,
        t.trip_status,
        t.started_at,
        t.completed_at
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
    exit('Booking not found.');
}

$statusLabels = [
    'AWAITING_DRIVER' => 'Waiting for Driver',
    'DRIVER_ASSIGNED' => 'Driver Assigned',
    'IN_PROGRESS' => 'Ride in Progress',
    'COMPLETED' => 'Completed',
    'CANCELLED' => 'Cancelled',
    'EXPIRED' => 'Expired'
];

$statusLabel = $statusLabels[$booking['status']] ?? $booking['status'];

$canTrack = in_array(
    $booking['status'],
    ['DRIVER_ASSIGNED', 'IN_PROGRESS'],
    true
);

$statusClass = match ($booking['status']) {
    'DRIVER_ASSIGNED' => 'status-assigned',
    'IN_PROGRESS' => 'status-progress',
    'COMPLETED' => 'status-completed',
    'CANCELLED' => 'status-cancelled',
    'EXPIRED' => 'status-expired',
    default => ''
};

$tripStatusLabels = [
    'ACCEPTED' => 'Ride Accepted',
    'TO_PICKUP' => 'Driver is on the way',
    'DRIVER_ARRIVED' => 'Driver has arrived',
    'ON_TRIP' => 'Your trip has started',
    'DONE' => 'Trip completed'
];

$initialTripStatus = $booking['trip_status'] ?? '';
$initialTripStatusLabel = $tripStatusLabels[$initialTripStatus]
    ?? 'Waiting for driver';

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Booking Details | SRJ RIDE</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #17324d;
        }

        header {
            background: #073b63;
            color: white;
            padding: 22px;
        }

        header h2 {
            margin: 0 0 5px;
        }

        header p {
            margin: 0;
        }

        .container {
            max-width: 850px;
            margin: 30px auto;
            padding: 20px;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #075374;
            font-weight: bold;
            text-decoration: none;
        }

        .booking-card {
            background: white;
            padding: 28px;
            border-radius: 15px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .booking-status {
            display: inline-block;
            padding: 9px 15px;
            border-radius: 20px;
            background: #fff3cd;
            color: #856404;
            font-weight: bold;
            font-size: 13px;
        }

        .status-assigned {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-progress {
            background: #e0f2fe;
            color: #075985;
        }

        .status-completed {
            background: #dcfce7;
            color: #166534;
        }

        .status-cancelled,
        .status-expired {
            background: #fee2e2;
            color: #991b1b;
        }

        .details {
            margin-top: 25px;
        }

        .detail-row {
            padding: 14px 0;
            border-bottom: 1px solid #e5eaf0;
        }

        .detail-row span {
            display: block;
            color: #718096;
            font-size: 13px;
            margin-bottom: 6px;
        }

        .detail-row strong {
            overflow-wrap: anywhere;
        }

        .driver-section {
            background: #f4f7fb;
            padding: 20px;
            border-radius: 12px;
            margin-top: 25px;
        }

        .driver-section h3 {
            color: #073b63;
            margin-top: 0;
        }

        .arrival-alert {
            display: none;
            background: #e8f7ed;
            color: #166534;
            border: 1px solid #b7e4c7;
            padding: 18px;
            border-radius: 12px;
            margin-top: 20px;
        }

        .arrival-alert h3 {
            margin: 0 0 8px;
            color: #166534;
        }

        .trip-progress {
            background: #f4f7fb;
            padding: 18px;
            border-radius: 12px;
            margin-top: 20px;
        }

        .trip-progress h3 {
            margin-top: 0;
            color: #073b63;
        }

        .trip-progress strong {
            color: #075374;
        }

        .action-button {
            display: inline-block;
            margin-top: 18px;
            padding: 12px 20px;
            background: #f5b82e;
            color: #17324d;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
        }

        .action-button:hover {
            background: #e6a817;
        }

        .muted {
            color: #718096;
            font-size: 13px;
        }

        @media (max-width: 600px) {
            .container {
                padding: 12px;
            }

            .booking-card {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>SRJ RIDE</h2>
    <p>Booking Details</p>
</header>

<main class="container">

    <a href="bookings.php" class="back-link">
        &larr; Back to My Bookings
    </a>

    <?php if ($bookingMessage): ?>
        <div style="
            background: #e0f2fe;
            color: #075985;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
        ">
            <?= e($bookingMessage) ?>
        </div>
    <?php endif; ?>

    <section class="booking-card">

        <h1>Booking #<?= (int) $booking['id'] ?></h1>

        <span
            id="bookingStatus"
            class="booking-status <?= e($statusClass) ?>"
            data-status="<?= e($booking['status']) ?>"
        >
            <?= e($statusLabel) ?>
        </span>

        <p id="statusUpdateMessage" class="muted">
            Checking for booking updates...
        </p>

        <div id="cancelBookingSection"
             style="<?= $booking['status'] === 'AWAITING_DRIVER' ? '' : 'display:none;' ?>">

            <form
                action="cancel-booking.php"
                method="POST"
                onsubmit="return confirm('Are you sure you want to cancel this booking?');"
            >
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <input
                    type="hidden"
                    name="booking_id"
                    value="<?= (int) $booking['id'] ?>"
                >

                <button
                    type="submit"
                    style="
                        margin-top: 15px;
                        padding: 12px 20px;
                        background: #dc3545;
                        color: white;
                        border: none;
                        border-radius: 8px;
                        font-weight: bold;
                        cursor: pointer;
                    "
                >
                    Cancel Booking
                </button>
            </form>
        </div>

        <div class="details">

            <div class="detail-row">
                <span>Pickup Location</span>
                <strong><?= e($booking['pickup_location']) ?></strong>
            </div>

            <div class="detail-row">
                <span>Destination</span>
                <strong><?= e($booking['destination']) ?></strong>
            </div>

            <div class="detail-row">
                <span>Pickup Date and Time</span>
                <strong>
                    <?= e(date('M d, Y h:i A', strtotime($booking['pickup_time']))) ?>
                </strong>
            </div>

            <div class="detail-row">
                <span>Estimated Fare</span>
                <strong>
                    ₱<?= number_format((float) $booking['estimated_fare'], 2) ?>
                </strong>
            </div>

            <div class="detail-row">
                <span>Booking Date</span>
                <strong>
                    <?= e(date('M d, Y h:i A', strtotime($booking['created_at']))) ?>
                </strong>
            </div>

        </div>

        <!-- Live trip progress -->
        <div class="trip-progress" id="tripProgress">
            <h3>Trip Progress</h3>

            <p>
                Current Status:
                <strong id="tripStatusText">
                    <?= e($initialTripStatusLabel) ?>
                </strong>
            </p>
        </div>

        <!-- Driver arrival alert -->
        <div class="arrival-alert" id="arrivalAlert">
            <h3>Driver Has Arrived!</h3>
            <p>
                Your driver has arrived at your pickup location.
                Please proceed to meet your driver.
            </p>
        </div>

        <div id="driverSection">

            <?php if ($booking['driver_id']): ?>

                <div class="driver-section">

                    <h3>Assigned Driver</h3>

                    <p>
                        <strong>Name:</strong>
                        <span id="driverName">
                            <?= e($booking['driver_name'] ?? 'Not available') ?>
                        </span>
                    </p>

                    <p>
                        <strong>Phone:</strong>
                        <span id="driverPhone">
                            <?= e($booking['driver_phone'] ?? 'Not available') ?>
                        </span>
                    </p>

                    <p>
                        <strong>Vehicle:</strong>
                        <span id="vehicleType">
                            <?= e($booking['vehicle_type'] ?? 'Not available') ?>
                        </span>
                    </p>

                    <p>
                        <strong>Plate Number:</strong>
                        <span id="plateNumber">
                            <?= e($booking['plate_number'] ?? 'Not available') ?>
                        </span>
                    </p>

                    <?php if ($canTrack): ?>
                        <a
                            href="live-location.php?booking_id=<?= (int) $booking['id'] ?>"
                            class="action-button"
                        >
                            View Live GPS Location
                        </a>
                    <?php endif; ?>

                </div>

            <?php elseif ($booking['status'] === 'AWAITING_DRIVER'): ?>

                <div class="driver-section">
                    <h3>Finding Your Driver</h3>

                    <p class="muted">
                        Your booking is waiting for an available driver to accept.
                    </p>
                </div>

            <?php endif; ?>

            <?php if ($booking['status'] === 'COMPLETED'): ?>
                <div class="driver-section">
                    <h3>Ride Completed</h3>
                    <p>Your ride has been successfully completed.</p>

                    <?php if ($booking['completed_at'] ?? false): ?>
                        <p>
                            <strong>Completed:</strong>
                            <?= e(date('M d, Y h:i A', strtotime($booking['completed_at']))) ?>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        </div>

    </section>

</main>

<script>
const bookingId = <?= (int) $booking['id'] ?>;

const statusLabels = {
    AWAITING_DRIVER: 'Waiting for Driver',
    DRIVER_ASSIGNED: 'Driver Assigned',
    IN_PROGRESS: 'Ride in Progress',
    COMPLETED: 'Completed',
    CANCELLED: 'Cancelled',
    EXPIRED: 'Expired'
};

const statusClasses = {
    AWAITING_DRIVER: '',
    DRIVER_ASSIGNED: 'status-assigned',
    IN_PROGRESS: 'status-progress',
    COMPLETED: 'status-completed',
    CANCELLED: 'status-cancelled',
    EXPIRED: 'status-expired'
};

const tripStatusLabels = {
    ACCEPTED: 'Ride Accepted',
    TO_PICKUP: 'Driver is on the way',
    DRIVER_ARRIVED: 'Driver has arrived',
    ON_TRIP: 'Your trip has started',
    DONE: 'Trip completed'
};

let previousTripStatus = <?= json_encode($initialTripStatus) ?>;
let previousDriverId = <?= json_encode($booking['driver_id']) ?>;

async function refreshBookingStatus() {

    try {

        const response = await fetch(
            'check-booking-status.php?id=' + bookingId,
            {
                cache: 'no-store',
                credentials: 'same-origin'
            }
        );

        if (!response.ok) {
            throw new Error('Unable to retrieve booking status.');
        }

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.message);
        }

        // Update booking status.
        const statusElement = document.getElementById('bookingStatus');

        statusElement.textContent =
            statusLabels[data.status] || data.status;

        statusElement.className =
            'booking-status ' + (statusClasses[data.status] || '');

        statusElement.dataset.status = data.status;

        // Update cancellation button visibility.
        const cancelSection =
            document.getElementById('cancelBookingSection');

        if (cancelSection) {
            cancelSection.style.display =
                data.status === 'AWAITING_DRIVER' ? 'block' : 'none';
        }

        // Update trip progress.
        const tripStatusText =
            document.getElementById('tripStatusText');

        tripStatusText.textContent =
            tripStatusLabels[data.trip_status] || 'Waiting for driver';

        // Show arrival alert.
        const arrivalAlert =
            document.getElementById('arrivalAlert');

        if (data.driver_arrived) {
            arrivalAlert.style.display = 'block';
        } else {
            arrivalAlert.style.display = 'none';
        }

        // Update assigned driver details.
        const driverSection =
            document.getElementById('driverSection');

        if (data.driver_id) {

            const driverChanged =
                String(previousDriverId) !== String(data.driver_id);

            if (
                driverChanged ||
                !document.getElementById('driverName')
            ) {

                driverSection.innerHTML = `
                    <div class="driver-section">
                        <h3>Assigned Driver</h3>

                        <p>
                            <strong>Name:</strong>
                            <span id="driverName"></span>
                        </p>

                        <p>
                            <strong>Phone:</strong>
                            <span id="driverPhone"></span>
                        </p>

                        <p>
                            <strong>Vehicle:</strong>
                            <span id="vehicleType"></span>
                        </p>

                        <p>
                            <strong>Plate Number:</strong>
                            <span id="plateNumber"></span>
                        </p>

                        <a
                            id="trackingLink"
                            href="live-location.php?booking_id=${bookingId}"
                            class="action-button"
                            style="display:none;"
                        >
                            View Live GPS Location
                        </a>
                    </div>
                `;
            }

            document.getElementById('driverName').textContent =
                data.driver_name || 'Not available';

            document.getElementById('driverPhone').textContent =
                data.driver_phone || 'Not available';

            document.getElementById('vehicleType').textContent =
                data.vehicle_type || 'Not available';

            document.getElementById('plateNumber').textContent =
                data.plate_number || 'Not available';

            const trackingLink =
                document.getElementById('trackingLink');

            if (trackingLink) {
                trackingLink.style.display =
                    ['DRIVER_ASSIGNED', 'IN_PROGRESS'].includes(data.status)
                        ? 'inline-block'
                        : 'none';
            }

        } else if (data.status === 'AWAITING_DRIVER') {

            driverSection.innerHTML = `
                <div class="driver-section">
                    <h3>Finding Your Driver</h3>
                    <p class="muted">
                        Your booking is waiting for an available driver to accept.
                    </p>
                </div>
            `;

        }

        if (data.status === 'COMPLETED') {

            driverSection.innerHTML = `
                <div class="driver-section">
                    <h3>Ride Completed</h3>
                    <p>Your ride has been successfully completed.</p>
                </div>
            `;

        } else if (
            ['CANCELLED', 'EXPIRED'].includes(data.status)
        ) {

            driverSection.innerHTML = `
                <div class="driver-section">
                    <h3>Booking ${statusLabels[data.status]}</h3>
                    <p class="muted">
                        This booking is no longer active.
                    </p>
                </div>
            `;
        }

        // Detect changes in trip progression.
        if (
            data.trip_status &&
            data.trip_status !== previousTripStatus
        ) {
            document.getElementById('statusUpdateMessage').textContent =
                'Your ride status has been updated.';
        } else {
            document.getElementById('statusUpdateMessage').textContent =
                'Last updated: ' + new Date().toLocaleTimeString();
        }

        previousTripStatus = data.trip_status;
        previousDriverId = data.driver_id;

        // Stop polling when the booking is no longer active.
        if (
            ['COMPLETED', 'CANCELLED', 'EXPIRED'].includes(data.status)
        ) {
            clearInterval(statusRefreshInterval);
        }

    } catch (error) {

        console.error('Booking status update:', error);

        document.getElementById('statusUpdateMessage').textContent =
            'Unable to refresh status. Retrying shortly...';
    }
}

refreshBookingStatus();

const statusRefreshInterval = setInterval(
    refreshBookingStatus,
    5000
);
</script>

</body>
</html>
