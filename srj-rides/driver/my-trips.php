
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['DRIVER']);

date_default_timezone_set('Asia/Manila');

$stmt = $pdo->prepare("
    SELECT
        t.id AS trip_id,
        t.trip_status,
        b.id AS booking_id,
        b.pickup_location,
        b.destination,
        b.pickup_time,
        b.estimated_fare,
        student.full_name AS student_name
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    INNER JOIN users student ON student.id = b.student_id
    WHERE b.driver_id = ?
      AND t.trip_status IN (
          'ACCEPTED',
          'TO_PICKUP',
          'DRIVER_ARRIVED',
          'ON_TRIP'
      )
    ORDER BY b.pickup_time ASC
");

$stmt->execute([$_SESSION['user_id']]);
$trips = $stmt->fetchAll();

$nextActions = [
    'ACCEPTED' => [
        'next' => 'TO_PICKUP',
        'label' => 'Start Going to Pickup'
    ],
    'TO_PICKUP' => [
        'next' => 'DRIVER_ARRIVED',
        'label' => 'Mark as Arrived'
    ],
    'DRIVER_ARRIVED' => [
        'next' => 'ON_TRIP',
        'label' => 'Start Trip'
    ],
    'ON_TRIP' => [
        'next' => 'DONE',
        'label' => 'Complete Trip'
    ]
];

function tripStatusLabel(string $status): string
{
    return match ($status) {
        'ACCEPTED' => 'Ride Accepted',
        'TO_PICKUP' => 'Going to Pickup',
        'DRIVER_ARRIVED' => 'Driver Arrived',
        'ON_TRIP' => 'Passenger On Board',
        'DONE' => 'Completed',
        default => $status
    };
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Trips | SRJ RIDE</title>

    <style>
        body {
            margin: 0;
            padding: 25px;
            font-family: Arial, sans-serif;
            background: #f3f6fa;
            color: #172b4d;
        }

        .container {
            max-width: 950px;
            margin: auto;
        }

        h2 {
            color: #075374;
        }

        .trip-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 18px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
        }

        .trip-card h3 {
            margin-top: 0;
        }

        .trip-status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            background: #e6f2f8;
            color: #075374;
            font-size: 13px;
            font-weight: bold;
        }

        .trip-status.arrived {
            background: #fff0c2;
            color: #805900;
        }

        .trip-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
            margin-top: 18px;
        }

        .trip-actions a,
        .trip-actions button {
            display: inline-block;
            padding: 11px 15px;
            border: 0;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
            font-size: 14px;
        }

        .primary {
            background: #075374;
            color: white;
        }

        .secondary {
            background: #f4a300;
            color: #172b4d;
        }

        .empty {
            background: white;
            padding: 25px;
            border-radius: 12px;
        }

        @media (max-width: 600px) {
            body {
                padding: 15px;
            }

            .trip-card {
                padding: 17px;
            }

            .trip-actions a,
            .trip-actions button {
                width: 100%;
                text-align: center;
                box-sizing: border-box;
            }

            .trip-actions form {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <h2>My Active Trips</h2>

    <?php if (!$trips): ?>

        <div class="empty">
            You currently have no active trips.
        </div>

    <?php else: ?>

        <?php foreach ($trips as $trip): ?>

            <?php $action = $nextActions[$trip['trip_status']]; ?>

            <div class="trip-card">

                <h3>Booking #<?= (int) $trip['booking_id'] ?></h3>

                <p>
                    <strong>Student:</strong>
                    <?= e($trip['student_name']) ?>
                </p>

                <p>
                    <strong>Pickup:</strong>
                    <?= e($trip['pickup_location']) ?>
                </p>

                <p>
                    <strong>Destination:</strong>
                    <?= e($trip['destination']) ?>
                </p>

                <p>
                    <strong>Pickup Time:</strong>
                    <?= e($trip['pickup_time']) ?>
                </p>

                <p>
                    <strong>Estimated Fare:</strong>
                    ₱<?= number_format((float) $trip['estimated_fare'], 2) ?>
                </p>

                <p>
                    <span class="trip-status <?= $trip['trip_status'] === 'DRIVER_ARRIVED' ? 'arrived' : '' ?>">
                        <?= e(tripStatusLabel($trip['trip_status'])) ?>
                    </span>
                </p>

                <div class="trip-actions">

                    <a
                        class="secondary"
                        href="live-location.php?booking_id=<?= (int) $trip['booking_id'] ?>"
                    >
                        View Live Map
                    </a>

                    <form
                        method="POST"
                        action="update-trip-status.php"
                        onsubmit="return confirm('<?= e($action['label']) ?>?');"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="booking_id"
                            value="<?= (int) $trip['booking_id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="next_status"
                            value="<?= e($action['next']) ?>"
                        >

                        <button type="submit" class="primary">
                            <?= e($action['label']) ?>
                        </button>

                    </form>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

    <p>
        <a href="dashboard.php">← Back to Dashboard</a>
    </p>

</div>

</body>
</html>
