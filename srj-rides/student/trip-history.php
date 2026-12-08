
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT']);

date_default_timezone_set('Asia/Manila');

$stmt = $pdo->prepare("
    SELECT
        t.id AS trip_id,
        t.trip_status,
        t.actual_fare,
        t.started_at,
        t.completed_at,
        b.id AS booking_id,
        b.pickup_location,
        b.destination,
        b.estimated_fare,
        b.pickup_time,
        driver.full_name AS driver_name
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    LEFT JOIN users driver ON driver.id = b.driver_id
    WHERE b.student_id = ?
      AND b.status = 'COMPLETED'
      AND t.trip_status = 'DONE'
    ORDER BY t.completed_at DESC, t.id DESC
");

$stmt->execute([$_SESSION['user_id']]);
$trips = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Trip History | SRJ RIDE</title>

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

        .trip-card {
            background: white;
            padding: 23px;
            border-radius: 13px;
            margin-bottom: 17px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .completed-badge {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            background: #e8f7ed;
            color: #237a3b;
            font-size: 13px;
            font-weight: bold;
        }

        .route {
            font-size: 17px;
            font-weight: bold;
            line-height: 1.7;
            margin: 16px 0;
        }

        .details {
            color: #64748b;
            line-height: 1.9;
        }

        .fare {
            color: #075b91;
            font-size: 19px;
            font-weight: bold;
            margin-top: 12px;
        }

        .empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 13px;
        }

        .button {
            display: inline-block;
            padding: 11px 17px;
            background: #f5b82e;
            color: #17324d;
            text-decoration: none;
            border-radius: 8px;
            font-weight: bold;
        }
    </style>
</head>

<body>

<header>
    <h2>SRJ RIDE</h2>
    <p>My Trip History</p>
</header>

<main class="container">

    <h1>Completed Trips</h1>

    <p>Review your previous rides and trip details.</p>

    <?php if (empty($trips)): ?>

        <div class="empty">
            <h3>No completed trips yet</h3>
            <p>Your completed rides will appear here.</p>
        </div>

    <?php else: ?>

        <?php foreach ($trips as $trip): ?>

            <?php
                $fare = $trip['actual_fare'] !== null
                    ? (float) $trip['actual_fare']
                    : (float) $trip['estimated_fare'];
            ?>

            <section class="trip-card">

                <span class="completed-badge">
                    ✓ Completed
                </span>

                <h3>Booking #<?= (int) $trip['booking_id'] ?></h3>

                <div class="route">
                    <?= e($trip['pickup_location']) ?>
                    <br>
                    ↓
                    <br>
                    <?= e($trip['destination']) ?>
                </div>

                <div class="details">

                    <div>
                        <strong>Driver:</strong>
                        <?= e($trip['driver_name'] ?? 'Driver information unavailable') ?>
                    </div>

                    <div>
                        <strong>Pickup Date:</strong>
                        <?= e(date('M d, Y h:i A', strtotime($trip['pickup_time']))) ?>
                    </div>

                    <div>
                        <strong>Trip Started:</strong>
                        <?= $trip['started_at']
                            ? e(date('M d, Y h:i A', strtotime($trip['started_at'])))
                            : 'Not recorded' ?>
                    </div>

                    <div>
                        <strong>Completed:</strong>
                        <?= $trip['completed_at']
                            ? e(date('M d, Y h:i A', strtotime($trip['completed_at'])))
                            : 'Not recorded' ?>
                    </div>

                </div>

                <div class="fare">
                    Fare: ₱<?= number_format($fare, 2) ?>
                </div>

            </section>

        <?php endforeach; ?>

    <?php endif; ?>

    <p>
        <a href="dashboard.php" class="button">
            ← Back to Dashboard
        </a>
    </p>

</main>

</body>
</html>
