
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['DRIVER']);

date_default_timezone_set('Asia/Manila');

$driverId = (int) $_SESSION['user_id'];
$fullName = $_SESSION['full_name'] ?? 'Driver';

// Get completed trips.
// The student's proposed fare is the accepted fare.
// Drivers cannot modify or counteroffer this amount.
$stmt = $pdo->prepare("
    SELECT
        t.id AS trip_id,
        t.started_at,
        t.completed_at,
        b.id AS booking_id,
        b.pickup_location,
        b.destination,
        b.pickup_time,
        b.estimated_fare AS accepted_fare,
        u.full_name AS student_name
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    INNER JOIN users u ON u.id = b.student_id
    WHERE b.driver_id = ?
      AND t.trip_status = 'DONE'
      AND b.status = 'COMPLETED'
    ORDER BY t.completed_at DESC, t.id DESC
");

$stmt->execute([$driverId]);
$trips = $stmt->fetchAll();

// Calculate total accepted fares.
$totalEarnings = 0;

foreach ($trips as $trip) {
    $totalEarnings += (float) $trip['accepted_fare'];
}

$totalCompleted = count($trips);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Trip History | SRJ RIDE</title>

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

        .header {
            background: #073b63;
            color: white;
            padding: 22px;
        }

        .header h2 {
            margin: 0 0 5px;
        }

        .header p {
            margin: 0;
        }

        .container {
            max-width: 1100px;
            margin: 30px auto;
            padding: 20px;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #075374;
            text-decoration: none;
            font-weight: bold;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 4px 15px #0000000d;
            border-left: 4px solid #075374;
        }

        .summary-card.earnings {
            border-left-color: #f5b82e;
        }

        .summary-card span {
            display: block;
            color: #718096;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .summary-card strong {
            font-size: 26px;
        }

        .history-card {
            background: white;
            padding: 25px;
            border-radius: 14px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .history-card h2 {
            margin-top: 0;
            color: #073b63;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #e5eaf0;
            font-size: 14px;
        }

        th {
            background: #f4f7fb;
            color: #52647a;
        }

        .fare {
            font-weight: bold;
            color: #237a3b;
            white-space: nowrap;
        }

        .completed {
            background: #e8f5e9;
            color: #237a3b;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .empty {
            text-align: center;
            padding: 35px 15px;
            color: #718096;
        }

        .fare-note {
            color: #718096;
            font-size: 13px;
            margin-top: 8px;
        }

        @media (max-width: 600px) {
            .container {
                padding: 12px;
                margin: 15px auto;
            }

            .history-card {
                padding: 15px;
            }
        }
    </style>

</head>

<body>

<header class="header">

    <h2>SRJ RIDE</h2>
    <p>Driver Trip History</p>

</header>

<main class="container">

    <a href="dashboard.php" class="back-link">
        &larr; Back to Dashboard
    </a>

    <h1>Welcome, <?= e($fullName) ?>!</h1>

    <p>Review your completed rides and accepted fares.</p>

    <section class="summary">

        <div class="summary-card">

            <span>Total Completed Trips</span>

            <strong>
                <?= number_format($totalCompleted) ?>
            </strong>

        </div>

        <div class="summary-card earnings">

            <span>Total Accepted Fares</span>

            <strong>
                ₱<?= number_format($totalEarnings, 2) ?>
            </strong>

            <div class="fare-note">
                Based on the fares accepted from students.
            </div>

        </div>

    </section>

    <section class="history-card">

        <h2>Completed Trips</h2>

        <?php if (empty($trips)): ?>

            <div class="empty">

                <h3>No Completed Trips Yet</h3>

                <p>Your completed rides will appear here.</p>

            </div>

        <?php else: ?>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Booking ID</th>
                            <th>Student</th>
                            <th>Pickup</th>
                            <th>Destination</th>
                            <th>Completed Date</th>
                            <th>Accepted Fare</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php foreach ($trips as $trip): ?>

                        <tr>

                            <td>
                                #<?= (int) $trip['booking_id'] ?>
                            </td>

                            <td>
                                <?= e($trip['student_name']) ?>
                            </td>

                            <td>
                                <?= e($trip['pickup_location']) ?>
                            </td>

                            <td>
                                <?= e($trip['destination']) ?>
                            </td>

                            <td>
                                <?php if ($trip['completed_at']): ?>

                                    <?= e(date(
                                        'M d, Y h:i A',
                                        strtotime($trip['completed_at'])
                                    )) ?>

                                <?php else: ?>

                                    Not recorded

                                <?php endif; ?>
                            </td>

                            <td class="fare">
                                ₱<?= number_format(
                                    (float) $trip['accepted_fare'],
                                    2
                                ) ?>
                            </td>

                            <td>
                                <span class="completed">
                                    Completed
                                </span>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
