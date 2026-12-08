
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['DRIVER']);

date_default_timezone_set('Asia/Manila');

$driverId = (int) $_SESSION['user_id'];

// Get driver's availability.
$availabilityQuery = $pdo->prepare("
    SELECT is_available
    FROM driver_profiles
    WHERE user_id = ?
    LIMIT 1
");

$availabilityQuery->execute([$driverId]);
$driverProfile = $availabilityQuery->fetch();

if (!$driverProfile) {
    exit('Driver profile not found.');
}

// Get available ride requests, excluding requests declined by this driver.
$stmt = $pdo->prepare("
    SELECT
        b.id,
        b.pickup_location,
        b.destination,
        b.pickup_time,
        b.estimated_fare,
        b.created_at,
        u.full_name AS student_name
    FROM bookings b
    INNER JOIN users u ON u.id = b.student_id
    WHERE b.status = 'AWAITING_DRIVER'
      AND NOT EXISTS (
          SELECT 1
          FROM booking_driver_responses r
          WHERE r.booking_id = b.id
            AND r.driver_id = ?
      )
    ORDER BY b.pickup_time ASC
");

$stmt->execute([$driverId]);
$requests = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ride Requests | SRJ RIDE</title>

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
            max-width: 900px;
            margin: 30px auto;
            padding: 20px;
        }

        .request-card {
            background: white;
            padding: 23px;
            border-radius: 14px;
            margin-bottom: 18px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .route {
            font-size: 17px;
            font-weight: bold;
            line-height: 1.8;
            margin: 15px 0;
        }

        .details {
            color: #64748b;
            line-height: 1.9;
        }

        .fare-box {
            background: #edf5fc;
            padding: 18px;
            border-radius: 10px;
            margin-top: 18px;
        }

        .fare-label {
            color: #64748b;
            font-size: 14px;
            font-weight: bold;
        }

        .fare {
            font-size: 28px;
            color: #073b63;
            font-weight: bold;
            margin-top: 6px;
        }

        .fare-note {
            font-size: 13px;
            color: #64748b;
            margin-top: 8px;
        }

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .actions button {
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
        }

        .accept {
            background: #073b63;
            color: white;
        }

        .decline {
            background: #feecec;
            color: #b42318;
        }

        .availability {
            background: white;
            padding: 18px;
            border-radius: 12px;
            margin-bottom: 22px;
        }

        .availability button {
            padding: 10px 16px;
            border: none;
            border-radius: 8px;
            background: #f5b82e;
            color: #17324d;
            font-weight: bold;
            cursor: pointer;
        }

        .empty {
            background: white;
            padding: 30px;
            border-radius: 12px;
            text-align: center;
        }

        .notice {
            padding: 13px;
            background: #e8f7ed;
            color: #237a3b;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .fare-policy {
            background: #fff8e6;
            color: #795b12;
            padding: 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-top: 12px;
        }

        @media(max-width: 500px) {
            .actions {
                flex-direction: column;
            }

            .actions form,
            .actions button {
                width: 100%;
                box-sizing: border-box;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>SRJ RIDE</h2>
    <p>Driver Ride Requests</p>
</header>

<main class="container">

    <h1>Ride Requests</h1>

    <?php if (isset($_GET['result']) && $_GET['result'] === 'accepted'): ?>

        <div class="notice">
            Ride request accepted successfully!
        </div>

    <?php elseif (isset($_GET['result']) && $_GET['result'] === 'declined'): ?>

        <div class="notice">
            Ride request declined.
        </div>

    <?php endif; ?>

    <section class="availability">

        <strong>Your Availability:</strong>

        <?= $driverProfile['is_available'] ? 'Available' : 'Unavailable' ?>

        <form method="POST"
              action="update-availability.php"
              style="margin-top:12px;">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <input type="hidden"
                   name="available"
                   value="<?= $driverProfile['is_available'] ? '0' : '1' ?>">

            <button type="submit">
                <?= $driverProfile['is_available']
                    ? 'Go Unavailable'
                    : 'Go Available' ?>
            </button>

        </form>

    </section>

    <?php if (!$driverProfile['is_available']): ?>

        <div class="empty">
            <h3>You are currently unavailable</h3>
            <p>Set your availability to Available to receive ride requests.</p>
        </div>

    <?php elseif (empty($requests)): ?>

        <div class="empty">
            <h3>No ride requests yet</h3>
            <p>New student ride requests will appear here.</p>
        </div>

    <?php else: ?>

        <?php foreach ($requests as $request): ?>

            <section class="request-card">

                <span style="color:#64748b;">
                    Booking #<?= e($request['id']) ?>
                </span>

                <h3><?= e($request['student_name']) ?></h3>

                <div class="route">
                    <?= e($request['pickup_location']) ?>
                    <br>↓<br>
                    <?= e($request['destination']) ?>
                </div>

                <div class="details">

                    <div>
                        Pickup:
                        <?= e(date(
                            'M d, Y h:i A',
                            strtotime($request['pickup_time'])
                        )) ?>
                    </div>

                    <div>
                        Requested:
                        <?= e(date(
                            'M d, Y h:i A',
                            strtotime($request['created_at'])
                        )) ?>
                    </div>

                </div>

                <div class="fare-box">

                    <div class="fare-label">
                        STUDENT'S PROPOSED FARE
                    </div>

                    <div class="fare">
                        ₱<?= number_format(
                            (float) $request['estimated_fare'],
                            2
                        ) ?>
                    </div>

                    <div class="fare-note">
                        This is the fare proposed by the student.
                    </div>

                </div>

                <div class="fare-policy">
                    You may accept or decline this proposed fare.
                    Fare counteroffers are not available.
                </div>

                <div class="actions">

                    <form method="POST" action="respond-ride.php">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden"
                               name="booking_id"
                               value="<?= e($request['id']) ?>">

                        <input type="hidden"
                               name="response"
                               value="ACCEPT">

                        <button type="submit" class="accept">
                            Accept Ride
                        </button>

                    </form>

                    <form method="POST" action="respond-ride.php">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden"
                               name="booking_id"
                               value="<?= e($request['id']) ?>">

                        <input type="hidden"
                               name="response"
                               value="DECLINE">

                        <button type="submit" class="decline">
                            Decline
                        </button>

                    </form>

                </div>

            </section>

        <?php endforeach; ?>

    <?php endif; ?>

    <p>
        <a href="dashboard.php">← Back to Dashboard</a>
    </p>

</main>

</body>
</html>
