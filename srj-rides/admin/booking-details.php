
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

date_default_timezone_set('Asia/Manila');

// Retrieve and clear the cancellation result message.
$bookingMessage = $_SESSION['booking_message'] ?? '';
unset($_SESSION['booking_message']);

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    header('Location: bookings.php?error=invalid_booking');
    exit;
}

// Retrieve booking, student, driver, vehicle, and trip information.
$stmt = $pdo->prepare("
    SELECT
        b.id,
        b.pickup_location,
        b.destination,
        b.pickup_latitude,
        b.pickup_longitude,
        b.destination_latitude,
        b.destination_longitude,
        b.pickup_time,
        b.estimated_fare,
        b.status AS booking_status,
        b.created_at AS booking_date,

        s.id AS student_id,
        s.full_name AS student_name,
        s.email AS student_email,
        s.phone AS student_phone,

        d.id AS driver_id,
        d.full_name AS driver_name,
        d.email AS driver_email,
        d.phone AS driver_phone,

        dp.vehicle_type,
        dp.plate_number,

        t.id AS trip_id,
        t.trip_status,
        t.actual_fare,
        t.started_at,
        t.completed_at

    FROM bookings b

    INNER JOIN users s
        ON s.id = b.student_id

    LEFT JOIN users d
        ON d.id = b.driver_id

    LEFT JOIN driver_profiles dp
        ON dp.user_id = d.id

    LEFT JOIN trips t
        ON t.booking_id = b.id

    WHERE b.id = ?

    LIMIT 1
");

$stmt->execute([$bookingId]);

$booking = $stmt->fetch();

if (!$booking) {
    header('Location: bookings.php?error=not_found');
    exit;
}

function adminBookingStatusLabel($status): string
{
    if (!$status) {
        return 'Not Available';
    }

    return ucwords(strtolower(str_replace('_', ' ', $status)));
}

function adminBookingStatusColor($status): string
{
    return match ($status) {
        'AWAITING_DRIVER' => '#f59e0b',
        'DRIVER_ASSIGNED' => '#2563eb',
        'IN_PROGRESS' => '#0891b2',
        'COMPLETED', 'DONE' => '#16a34a',
        'CANCELLED' => '#dc2626',
        'EXPIRED' => '#64748b',
        'ACCEPTED' => '#2563eb',
        'TO_PICKUP' => '#0d9488',
        'DRIVER_ARRIVED' => '#16a34a',
        'ON_TRIP' => '#0891b2',
        default => '#64748b'
    };
}

function adminFormatDate($date): string
{
    if (empty($date)) {
        return 'Not available';
    }

    $timestamp = strtotime($date);

    return $timestamp
        ? date('M d, Y h:i A', $timestamp)
        : 'Not available';
}

$tripStatus = $booking['trip_status'] ?? null;

$fare = (float) $booking['estimated_fare'];

$actualFare = $booking['actual_fare'] !== null
    ? (float) $booking['actual_fare']
    : null;

$canAdminCancel = $booking['booking_status'] === 'AWAITING_DRIVER';

$fareLabel = !empty($booking['driver_id'])
    ? 'Accepted Fare'
    : 'Proposed Fare';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Booking Details | SRJ RIDE</title>

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    >

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            background: #f4f7fb;
            color: #172b4d;
            font-family: Arial, sans-serif;
            margin: 0;
        }

        .page-container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-header h2 {
            font-weight: 700;
            margin-bottom: 5px;
        }

        .page-header p {
            color: #64748b;
            margin: 0;
        }

        .back-link {
            display: inline-block;
            background: #075374;
            color: white;
            padding: 10px 17px;
            border-radius: 8px;
            text-decoration: none;
        }

        .back-link:hover {
            background: #004b69;
            color: white;
        }

        .detail-card {
            background: white;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .detail-card h5 {
            font-weight: 700;
            color: #075374;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e5e7eb;
        }

        .detail-label {
            color: #64748b;
            font-size: 12px;
            margin-bottom: 5px;
        }

        .detail-value {
            color: #172b4d;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .detail-item {
            margin-bottom: 20px;
        }

        .status-badge {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            color: white;
            font-size: 12px;
            font-weight: 700;
        }

        .fare-value {
            color: #237a3b;
            font-size: 25px;
            font-weight: 700;
        }

        .route-box {
            background: #f8fafc;
            border-radius: 10px;
            padding: 17px;
            border: 1px solid #e2e8f0;
        }

        .route-location {
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .route-divider {
            border-left: 2px dashed #cbd5e1;
            height: 25px;
            margin: 8px 0 8px 5px;
        }

        .route-dot {
            display: inline-block;
            width: 11px;
            height: 11px;
            border-radius: 50%;
            margin-right: 9px;
        }

        .pickup-dot {
            background: #16a34a;
        }

        .destination-dot {
            background: #dc2626;
        }

        .info-note {
            background: #eff6ff;
            color: #1e40af;
            padding: 13px 15px;
            border-radius: 8px;
            font-size: 13px;
        }

        .cancellation-card {
            border: 1px solid #fecaca;
        }

        .cancellation-card h5 {
            color: #b91c1c;
        }

        .cancellation-warning {
            background: #fef2f2;
            color: #991b1b;
            border-radius: 8px;
            padding: 14px;
            font-size: 14px;
            margin-bottom: 18px;
        }

        .cancel-button {
            background: #dc2626;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 11px 20px;
            font-weight: 700;
        }

        .cancel-button:hover {
            background: #b91c1c;
        }

        .cancel-button:disabled {
            opacity: .6;
            cursor: not-allowed;
        }

        @media (max-width: 600px) {

            .page-container {
                margin: 20px auto;
                padding: 0 12px;
            }

            .detail-card {
                padding: 18px;
            }

            .page-header h2 {
                font-size: 23px;
            }

        }

    </style>

</head>

<body>

<div class="page-container">

    <div class="page-header">

        <div>
            <h2>Booking Details</h2>
            <p>
                Complete booking information for
                <strong>#<?= (int) $booking['id'] ?></strong>
            </p>
        </div>

        <a href="bookings.php" class="back-link">
            ← Back to Bookings
        </a>

    </div>

    <?php if ($bookingMessage !== ''): ?>

        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <?= e($bookingMessage) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Close"
            ></button>
        </div>

    <?php endif; ?>

    <!-- Booking Information -->
    <div class="detail-card">

        <h5>Booking Information</h5>

        <div class="row">

            <div class="col-md-4 detail-item">
                <div class="detail-label">Booking ID</div>
                <div class="detail-value">
                    #<?= (int) $booking['id'] ?>
                </div>
            </div>

            <div class="col-md-4 detail-item">
                <div class="detail-label">Booking Status</div>
                <div>
                    <span
                        class="status-badge"
                        style="background: <?= e(adminBookingStatusColor($booking['booking_status'])) ?>"
                    >
                        <?= e(adminBookingStatusLabel($booking['booking_status'])) ?>
                    </span>
                </div>
            </div>

            <div class="col-md-4 detail-item">
                <div class="detail-label">Booking Date</div>
                <div class="detail-value">
                    <?= e(adminFormatDate($booking['booking_date'])) ?>
                </div>
            </div>

            <div class="col-md-6 detail-item">
                <div class="detail-label">Scheduled Pickup</div>
                <div class="detail-value">
                    <?= e(adminFormatDate($booking['pickup_time'])) ?>
                </div>
            </div>

            <div class="col-md-6 detail-item">
                <div class="detail-label"><?= e($fareLabel) ?></div>
                <div class="fare-value">
                    ₱<?= number_format($fare, 2) ?>
                </div>
            </div>

        </div>

    </div>

    <!-- Admin Cancellation -->
    <?php if ($canAdminCancel): ?>

        <div class="detail-card cancellation-card">

            <h5>Administrator Booking Cancellation</h5>

            <div class="cancellation-warning">
                <strong>Warning:</strong>
                Cancelling this booking will notify the student and record
                the action in the activity logs. This action cannot be
                reversed from this page.
            </div>

            <form
                method="POST"
                action="update-booking-status.php"
                id="cancelBookingForm"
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

                <input
                    type="hidden"
                    name="action"
                    value="cancel"
                >

                <button
                    type="submit"
                    class="cancel-button"
                    id="cancelBookingButton"
                >
                    Cancel This Booking
                </button>

            </form>

        </div>

    <?php elseif ($booking['booking_status'] === 'CANCELLED'): ?>

        <div class="alert alert-danger">
            This booking has already been cancelled.
        </div>

    <?php elseif ($booking['booking_status'] === 'AWAITING_DRIVER'): ?>

        <div class="alert alert-warning">
            This booking is waiting for a driver.
        </div>

    <?php else: ?>

        <div class="info-note mb-4">
            Administrator cancellation is unavailable for this booking.
            Normal ride progression is managed by the assigned driver.
        </div>

    <?php endif; ?>

    <!-- Student Information -->
    <div class="detail-card">

        <h5>Student Information</h5>

        <div class="row">

            <div class="col-md-6 detail-item">
                <div class="detail-label">Student Name</div>
                <div class="detail-value">
                    <?= e($booking['student_name']) ?>
                </div>
            </div>

            <div class="col-md-6 detail-item">
                <div class="detail-label">Student ID</div>
                <div class="detail-value">
                    #<?= (int) $booking['student_id'] ?>
                </div>
            </div>

            <div class="col-md-6 detail-item">
                <div class="detail-label">Email Address</div>
                <div class="detail-value">
                    <?= e($booking['student_email']) ?>
                </div>
            </div>

            <div class="col-md-6 detail-item">
                <div class="detail-label">Phone Number</div>
                <div class="detail-value">
                    <?= e($booking['student_phone'] ?: 'Not provided') ?>
                </div>
            </div>

        </div>

    </div>

    <!-- Route Information -->
    <div class="detail-card">

        <h5>Ride Route</h5>

        <div class="route-box">

            <div>
                <span class="route-dot pickup-dot"></span>
                <span class="detail-label">PICKUP LOCATION</span>

                <div class="route-location ms-4">
                    <?= e($booking['pickup_location']) ?>
                </div>
            </div>

            <div class="route-divider"></div>

            <div>
                <span class="route-dot destination-dot"></span>
                <span class="detail-label">DESTINATION</span>

                <div class="route-location ms-4">
                    <?= e($booking['destination']) ?>
                </div>
            </div>

        </div>

    </div>

    <!-- Driver Information -->
    <div class="detail-card">

        <h5>Assigned Driver Information</h5>

        <?php if (!empty($booking['driver_id'])): ?>

            <div class="row">

                <div class="col-md-6 detail-item">
                    <div class="detail-label">Driver Name</div>
                    <div class="detail-value">
                        <?= e($booking['driver_name']) ?>
                    </div>
                </div>

                <div class="col-md-6 detail-item">
                    <div class="detail-label">Driver ID</div>
                    <div class="detail-value">
                        #<?= (int) $booking['driver_id'] ?>
                    </div>
                </div>

                <div class="col-md-6 detail-item">
                    <div class="detail-label">Email Address</div>
                    <div class="detail-value">
                        <?= e($booking['driver_email'] ?: 'Not provided') ?>
                    </div>
                </div>

                <div class="col-md-6 detail-item">
                    <div class="detail-label">Phone Number</div>
                    <div class="detail-value">
                        <?= e($booking['driver_phone'] ?: 'Not provided') ?>
                    </div>
                </div>

                <div class="col-md-6 detail-item">
                    <div class="detail-label">Vehicle Type</div>
                    <div class="detail-value">
                        <?= e($booking['vehicle_type'] ?: 'Not available') ?>
                    </div>
                </div>

                <div class="col-md-6 detail-item">
                    <div class="detail-label">Plate Number</div>
                    <div class="detail-value">
                        <?= e($booking['plate_number'] ?: 'Not available') ?>
                    </div>
                </div>

            </div>

        <?php else: ?>

            <div class="info-note">
                No driver has been assigned to this booking yet.
            </div>

        <?php endif; ?>

    </div>

    <!-- Trip Information -->
    <div class="detail-card">

        <h5>Trip Information</h5>

        <?php if (!empty($booking['trip_id'])): ?>

            <div class="row">

                <div class="col-md-4 detail-item">
                    <div class="detail-label">Trip ID</div>
                    <div class="detail-value">
                        #<?= (int) $booking['trip_id'] ?>
                    </div>
                </div>

                <div class="col-md-4 detail-item">
                    <div class="detail-label">Trip Status</div>

                    <div>
                        <span
                            class="status-badge"
                            style="background: <?= e(adminBookingStatusColor($tripStatus)) ?>"
                        >
                            <?= e(adminBookingStatusLabel($tripStatus)) ?>
                        </span>
                    </div>
                </div>

                <div class="col-md-4 detail-item">
                    <div class="detail-label">Accepted Fare</div>
                    <div class="detail-value">
                        ₱<?= number_format($fare, 2) ?>
                    </div>
                </div>

                <div class="col-md-6 detail-item">
                    <div class="detail-label">Trip Started</div>
                    <div class="detail-value">
                        <?= e(adminFormatDate($booking['started_at'])) ?>
                    </div>
                </div>

                <div class="col-md-6 detail-item">
                    <div class="detail-label">Trip Completed</div>
                    <div class="detail-value">
                        <?= e(adminFormatDate($booking['completed_at'])) ?>
                    </div>
                </div>

                <?php if ($actualFare !== null): ?>

                    <div class="col-md-6 detail-item">
                        <div class="detail-label">Recorded Actual Fare</div>
                        <div class="detail-value">
                            ₱<?= number_format($actualFare, 2) ?>
                        </div>
                    </div>

                <?php endif; ?>

            </div>

        <?php else: ?>

            <div class="info-note">
                No trip record has been created for this booking yet.
            </div>

        <?php endif; ?>

    </div>

    <div class="text-center mb-4">

        <a href="bookings.php" class="btn btn-primary px-4">
            Back to Booking List
        </a>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const cancelForm = document.getElementById('cancelBookingForm');
    const cancelButton = document.getElementById('cancelBookingButton');

    if (cancelForm && cancelButton) {

        cancelForm.addEventListener('submit', function (event) {

            const confirmed = confirm(
                'Are you sure you want to cancel booking #<?= (int) $booking['id'] ?>?'
            );

            if (!confirmed) {
                event.preventDefault();
                return;
            }

            cancelButton.disabled = true;
            cancelButton.textContent = 'Cancelling...';

        });

    }

});
</script>

</body>
</html>
