
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT']);

date_default_timezone_set('Asia/Manila');

$stmt = $pdo->prepare("
    SELECT
        id,
        pickup_location,
        destination,
        pickup_time,
        estimated_fare,
        status,
        created_at
    FROM bookings
    WHERE student_id = ?
    ORDER BY created_at DESC
");

$stmt->execute([$_SESSION['user_id']]);
$bookings = $stmt->fetchAll();

function booking_status_label(string $status): string
{
    $labels = [
        'AWAITING_DRIVER' => 'Awaiting Driver',
        'DRIVER_ASSIGNED' => 'Driver Assigned',
        'IN_PROGRESS' => 'In Progress',
        'COMPLETED' => 'Completed',
        'CANCELLED' => 'Cancelled',
        'EXPIRED' => 'Expired'
    ];

    return $labels[$status] ?? $status;
}

function booking_status_class(string $status): string
{
    $classes = [
        'AWAITING_DRIVER' => 'waiting',
        'DRIVER_ASSIGNED' => 'assigned',
        'IN_PROGRESS' => 'progress',
        'COMPLETED' => 'completed',
        'CANCELLED' => 'cancelled',
        'EXPIRED' => 'cancelled'
    ];

    return $classes[$status] ?? '';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Bookings | SRJ RIDE</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #17324d;
        }

        header {
            background: #073b63;
            color: white;
            padding: 20px;
        }

        .container {
            max-width: 950px;
            margin: 30px auto;
            padding: 20px;
        }

        .booking-card {
            background: white;
            padding: 22px;
            border-radius: 13px;
            margin-bottom: 16px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .route {
            font-size: 17px;
            font-weight: bold;
            margin: 12px 0;
            overflow-wrap: anywhere;
        }

        .details {
            color: #64748b;
            line-height: 1.8;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            background: #edf5fc;
            color: #075b91;
            font-size: 13px;
            font-weight: bold;
        }

        .waiting {
            background: #fff3cd;
            color: #856404;
        }

        .assigned {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .progress {
            background: #e0f2fe;
            color: #075985;
        }

        .completed {
            background: #e8f7ed;
            color: #237a3b;
        }

        .cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        .success {
            background: #e8f7ed;
            color: #237a3b;
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .button {
            display: inline-block;
            padding: 11px 17px;
            background: #f5b82e;
            color: #17324d;
            text-decoration: none;
            border-radius: 8px;
            font-weight: bold;
            border: none;
            margin-top: 15px;
        }

        .tracking-button {
            background: #075b91;
            color: white;
        }

        .details-button {
            background: #e8eef5;
            color: #073b63;
            margin-left: 6px;
        }

        .button:hover {
            opacity: .9;
        }

        .empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 13px;
        }

        @media (max-width: 600px) {
            .container {
                padding: 12px;
                margin: 15px auto;
            }

            .booking-card {
                padding: 18px;
            }

            .details-button {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>SRJ RIDE</h2>
    <p>My Bookings</p>
</header>

<main class="container">

    <h1>My Ride Bookings</h1>

    <?php if (isset($_GET['success'])): ?>
        <div class="success">
            Your ride request has been submitted successfully!
        </div>
    <?php endif; ?>

    <p>
        <a href="book-ride.php" class="button">+ Book a Ride</a>
    </p>

    <?php if (empty($bookings)): ?>

        <div class="empty">
            <h3>No bookings yet</h3>
            <p>Your ride requests will appear here.</p>
        </div>

    <?php else: ?>

        <?php foreach ($bookings as $booking): ?>

            <section class="booking-card">

                <span class="status <?= e(booking_status_class($booking['status'])) ?>">
                    <?= e(booking_status_label($booking['status'])) ?>
                </span>

                <h3>Booking #<?= e($booking['id']) ?></h3>

                <div class="route">
                    <?= e($booking['pickup_location']) ?>
                    <br>
                    ↓
                    <br>
                    <?= e($booking['destination']) ?>
                </div>

                <div class="details">

                    <div>
                        Pickup:
                        <?= e(date('M d, Y h:i A', strtotime($booking['pickup_time']))) ?>
                    </div>

                    <div>
                        Estimated Fare:
                        ₱<?= number_format((float) $booking['estimated_fare'], 2) ?>
                    </div>

                    <div>
                        Requested:
                        <?= e(date('M d, Y h:i A', strtotime($booking['created_at']))) ?>
                    </div>

                </div>

                <a
                    href="booking-details.php?id=<?= (int) $booking['id'] ?>"
                    class="button details-button"
                >
                    View Booking Details
                </a>

                <?php if (in_array(
                    $booking['status'],
                    ['DRIVER_ASSIGNED', 'IN_PROGRESS'],
                    true
                )): ?>

                    <a
                        href="live-location.php?booking_id=<?= (int) $booking['id'] ?>"
                        class="button tracking-button"
                    >
                        📍 View Driver's Live Location
                    </a>

                <?php elseif ($booking['status'] === 'COMPLETED'): ?>

                    <p class="details">
                        This ride has been completed.
                    </p>

                <?php endif; ?>

            </section>

        <?php endforeach; ?>

    <?php endif; ?>

    <p>
        <a href="dashboard.php">← Back to Dashboard</a>
    </p>

</main>

</body>
</html>
