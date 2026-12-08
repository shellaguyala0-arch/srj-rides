
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['DRIVER']);

date_default_timezone_set('Asia/Manila');

$fullName = $_SESSION['full_name'] ?? 'Driver';
$driverId = (int) $_SESSION['user_id'];

// Get driver availability and approval status.
$profileStmt = $pdo->prepare("
    SELECT is_available, approval_status
    FROM driver_profiles
    WHERE user_id = ?
    LIMIT 1
");

$profileStmt->execute([$driverId]);
$profile = $profileStmt->fetch();

$isAvailable = $profile && (int) $profile['is_available'] === 1;
$approvalStatus = $profile['approval_status'] ?? 'PENDING';

// Count incoming requests not yet declined by this driver.
$requestStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM bookings b
    WHERE b.status = 'AWAITING_DRIVER'
      AND NOT EXISTS (
          SELECT 1
          FROM booking_driver_responses r
          WHERE r.booking_id = b.id
            AND r.driver_id = ?
      )
");

$requestStmt->execute([$driverId]);
$incomingRequests = (int) $requestStmt->fetchColumn();

// Count active trips, including driver arrival status.
$activeStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    WHERE b.driver_id = ?
      AND t.trip_status IN (
          'ACCEPTED',
          'TO_PICKUP',
          'DRIVER_ARRIVED',
          'ON_TRIP'
      )
");

$activeStmt->execute([$driverId]);
$activeTrips = (int) $activeStmt->fetchColumn();

// Get completed trip count and total accepted fares.
// The student's estimated_fare is the agreed fare.
$earningsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS completed_trips,
        COALESCE(SUM(b.estimated_fare), 0) AS total_earnings
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    WHERE b.driver_id = ?
      AND t.trip_status = 'DONE'
      AND b.status = 'COMPLETED'
");

$earningsStmt->execute([$driverId]);
$earnings = $earningsStmt->fetch();

$completedTrips = (int) ($earnings['completed_trips'] ?? 0);
$totalEarnings = (float) ($earnings['total_earnings'] ?? 0);

// Get the latest active trip.
$latestStmt = $pdo->prepare("
    SELECT
        b.id,
        b.pickup_location,
        b.destination,
        b.status,
        b.pickup_time,
        b.estimated_fare,
        s.full_name AS student_name,
        t.trip_status
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    INNER JOIN users s ON s.id = b.student_id
    WHERE b.driver_id = ?
      AND t.trip_status IN (
          'ACCEPTED',
          'TO_PICKUP',
          'DRIVER_ARRIVED',
          'ON_TRIP'
      )
    ORDER BY t.created_at DESC
    LIMIT 1
");

$latestStmt->execute([$driverId]);
$latestTrip = $latestStmt->fetch();

// Get the five latest completed trips.
// Display the original accepted fare.
$recentStmt = $pdo->prepare("
    SELECT
        b.id,
        b.pickup_location,
        b.destination,
        b.estimated_fare AS accepted_fare,
        s.full_name AS student_name,
        t.completed_at
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    INNER JOIN users s ON s.id = b.student_id
    WHERE b.driver_id = ?
      AND t.trip_status = 'DONE'
      AND b.status = 'COMPLETED'
    ORDER BY t.completed_at DESC, t.id DESC
    LIMIT 5
");

$recentStmt->execute([$driverId]);
$recentTrips = $recentStmt->fetchAll();

function driverStatusClass($status)
{
    return match ($status) {
        'TO_PICKUP' => 'status-assigned',
        'DRIVER_ARRIVED' => 'status-arrived',
        'ON_TRIP' => 'status-progress',
        'DONE' => 'status-completed',
        default => 'status-waiting'
    };
}

function driverStatusLabel($status)
{
    return match ($status) {
        'ACCEPTED' => 'Ride Accepted',
        'TO_PICKUP' => 'Going to Pickup',
        'DRIVER_ARRIVED' => 'Driver Arrived',
        'ON_TRIP' => 'Trip in Progress',
        'DONE' => 'Completed',
        default => 'Waiting'
    };
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Driver Dashboard | SRJ RIDE</title>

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

        .dashboard-header {
            background: #073b63;
            color: white;
            padding: 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .dashboard-header h2 {
            margin: 0;
        }

        .dashboard-header p {
            margin-bottom: 0;
            color: #dbeafe;
        }

        .dashboard-content {
            max-width: 1100px;
            margin: 30px auto;
            padding: 20px;
        }

        .welcome-card,
        .content-card {
            background: white;
            padding: 28px;
            border-radius: 16px;
            box-shadow: 0 4px 15px #0000000d;
            margin-bottom: 22px;
        }

        .welcome-card > p {
            color: #718096;
        }

        .section-title {
            margin: 28px 0 15px;
            font-size: 20px;
            color: #073b63;
        }

        .status {
            display: inline-block;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin: 5px 5px 5px 0;
        }

        .online {
            background: #e8f5e9;
            color: #237a3b;
        }

        .offline {
            background: #fee2e2;
            color: #991b1b;
        }

        .approved {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-waiting {
            background: #fff3cd;
            color: #856404;
        }

        .status-assigned {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-arrived {
            background: #e8f5e9;
            color: #237a3b;
        }

        .status-progress {
            background: #e0f2fe;
            color: #075985;
        }

        .status-completed {
            background: #dcfce7;
            color: #166534;
        }

        .availability-box {
            background: #f4f7fb;
            border: 1px solid #e2eaf1;
            padding: 18px;
            border-radius: 12px;
            margin-top: 22px;
        }

        .availability-box p {
            color: #64748b;
            line-height: 1.5;
        }

        .availability-button {
            display: inline-block;
            padding: 11px 19px;
            border: none;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
        }

        .make-unavailable {
            background: #dc3545;
            color: white;
        }

        .make-available {
            background: #16a36a;
            color: white;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
        }

        .stat-card {
            background: #f4f7fb;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #e2eaf1;
            border-left: 4px solid #0b537c;
        }

        .stat-card.yellow {
            border-left-color: #f5b82e;
        }

        .stat-card.green {
            border-left-color: #16a36a;
        }

        .stat-card span {
            display: block;
            color: #718096;
            font-size: 13px;
            margin-bottom: 10px;
        }

        .stat-card strong {
            font-size: 26px;
            overflow-wrap: anywhere;
        }

        .dashboard-links {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .dashboard-card {
            background: #f4f7fb;
            padding: 22px;
            border-radius: 12px;
            border: 1px solid #e2eaf1;
        }

        .dashboard-card h3 {
            margin-top: 0;
            color: #073b63;
        }

        .dashboard-card p {
            color: #718096;
            line-height: 1.6;
            font-size: 14px;
        }

        .dashboard-button {
            display: inline-block;
            margin-top: 10px;
            background: #f5b82e;
            color: #17324d;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
        }

        .dashboard-button:hover {
            background: #e6a817;
        }

        .latest-trip {
            background: #f4f7fb;
            border: 1px solid #e2eaf1;
            padding: 20px;
            border-radius: 12px;
            margin-top: 25px;
        }

        .latest-trip h3 {
            margin-top: 0;
            color: #073b63;
        }

        .latest-trip p {
            margin: 10px 0;
            color: #52647a;
            overflow-wrap: anywhere;
        }

        .recent-trip {
            padding: 16px 0;
            border-bottom: 1px solid #e5eaf0;
        }

        .recent-trip:last-child {
            border-bottom: none;
        }

        .recent-trip h3 {
            margin: 0 0 10px;
            color: #073b63;
            font-size: 16px;
        }

        .recent-trip p {
            margin: 6px 0;
            color: #64748b;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .accepted-fare {
            color: #237a3b !important;
            font-weight: bold;
        }

        .empty-state {
            color: #718096;
            padding: 18px 0;
        }

        .logout-button {
            background: transparent;
            border: 1px solid white;
            color: white;
            padding: 9px 15px;
            border-radius: 8px;
            cursor: pointer;
        }

        .logout-button:hover {
            background: white;
            color: #073b63;
        }

        .notification-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: white;
            text-decoration: none;
            font-weight: bold;
            padding: 9px 13px;
            border: 1px solid white;
            border-radius: 8px;
        }

        .notification-link:hover {
            background: white;
            color: #073b63;
        }

        .notification-badge {
            display: none;
            min-width: 21px;
            height: 21px;
            padding: 2px 6px;
            border-radius: 20px;
            background: #f5b82e;
            color: #17324d;
            font-size: 12px;
            text-align: center;
            font-weight: bold;
        }

        .header-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            margin-left: auto;
        }

        .header-actions form {
            margin: 0;
        }

        @media (max-width: 850px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 600px) {

            .dashboard-content {
                margin: 15px auto;
                padding: 12px;
            }

            .welcome-card,
            .content-card {
                padding: 20px;
            }

            .stats-grid,
            .dashboard-links {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-card strong {
                font-size: 23px;
            }

            .header-actions {
                flex-wrap: wrap;
                margin-left: 0;
            }
        }

    </style>

</head>

<body>

<header class="dashboard-header">

    <div>
        <h2>SRJ RIDE</h2>
        <p>Driver Dashboard</p>
    </div>

    <div class="header-actions">

        <a href="notifications.php" class="notification-link">
            🔔 Notifications
            <span id="notificationBadge" class="notification-badge">0</span>
        </a>

        <form method="POST" action="../logout.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <button class="logout-button" type="submit">
                Log Out
            </button>

        </form>

    </div>

</header>

<main class="dashboard-content">

    <!-- Welcome and Availability -->
    <section class="welcome-card">

        <h1>Welcome, <?= e($fullName) ?>!</h1>

        <p>Here's your driving activity and ride overview.</p>

        <span class="status approved">
            <?= e($approvalStatus) ?> Driver
        </span>

        <span class="status <?= $isAvailable ? 'online' : 'offline' ?>">
            <?= $isAvailable ? 'Online / Available' : 'Offline / Unavailable' ?>
        </span>

        <div class="availability-box">

            <h3>Driver Availability</h3>

            <p>
                <?= $isAvailable
                    ? 'You are currently available to receive student ride requests.'
                    : 'You are currently unavailable and will not receive new ride requests.' ?>
            </p>

            <form method="POST" action="update-availability.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <input
                    type="hidden"
                    name="available"
                    value="<?= $isAvailable ? '0' : '1' ?>"
                >

                <button
                    type="submit"
                    class="availability-button <?= $isAvailable ? 'make-unavailable' : 'make-available' ?>"
                >
                    <?= $isAvailable ? 'Go Unavailable' : 'Go Available' ?>
                </button>

            </form>

            <p>
                <small>
                    After changing your availability, you will be redirected
                    to Ride Requests.
                </small>
            </p>

        </div>

    </section>

    <!-- Statistics -->
    <section class="content-card">

        <h2 class="section-title">My Driving Overview</h2>

        <div class="stats-grid">

            <div class="stat-card yellow">
                <span>Incoming Requests</span>
                <strong><?= number_format($incomingRequests) ?></strong>
            </div>

            <div class="stat-card">
                <span>Active Trips</span>
                <strong><?= number_format($activeTrips) ?></strong>
            </div>

            <div class="stat-card green">
                <span>Completed Trips</span>
                <strong><?= number_format($completedTrips) ?></strong>
            </div>

            <div class="stat-card">
                <span>Total Accepted Fares</span>
                <strong>₱<?= number_format($totalEarnings, 2) ?></strong>
            </div>

        </div>

    </section>

    <!-- Latest Active Trip -->
    <section class="content-card">

        <h2 class="section-title">My Current Active Ride</h2>

        <?php if ($latestTrip): ?>

            <div class="latest-trip">

                <h3>
                    Booking #<?= (int) $latestTrip['id'] ?>
                </h3>

                <span class="status <?= e(driverStatusClass($latestTrip['trip_status'])) ?>">
                    <?= e(driverStatusLabel($latestTrip['trip_status'])) ?>
                </span>

                <p>
                    <strong>Student:</strong>
                    <?= e($latestTrip['student_name']) ?>
                </p>

                <p>
                    <strong>Pickup:</strong>
                    <?= e($latestTrip['pickup_location']) ?>
                </p>

                <p>
                    <strong>Destination:</strong>
                    <?= e($latestTrip['destination']) ?>
                </p>

                <p>
                    <strong>Pickup Time:</strong>
                    <?= e(date(
                        'M d, Y h:i A',
                        strtotime($latestTrip['pickup_time'])
                    )) ?>
                </p>

                <p class="accepted-fare">
                    <strong>Accepted Fare:</strong>
                    ₱<?= number_format(
                        (float) $latestTrip['estimated_fare'],
                        2
                    ) ?>
                </p>

                <a href="my-trips.php" class="dashboard-button">
                    Continue My Trip
                </a>

                <a
                    href="live-location.php?booking_id=<?= (int) $latestTrip['id'] ?>"
                    class="dashboard-button"
                >
                    Open Live GPS
                </a>

            </div>

        <?php else: ?>

            <p class="empty-state">
                You currently have no active trips.
                Accepted rides will appear here.
            </p>

        <?php endif; ?>

    </section>

    <!-- Driver Services -->
    <section class="content-card">

        <h2 class="section-title">Driver Services</h2>

        <div class="dashboard-links">

            <div class="dashboard-card">

                <h3>Ride Requests</h3>

                <p>
                    View incoming student bookings, accept or decline
                    requests, and manage your availability.
                </p>

                <a href="ride-requests.php" class="dashboard-button">
                    View Ride Requests
                </a>

            </div>

            <div class="dashboard-card">

                <h3>My Active Trips</h3>

                <p>
                    Manage accepted rides, update trip progress,
                    and complete passenger trips.
                </p>

                <a href="my-trips.php" class="dashboard-button">
                    View My Trips
                </a>

            </div>

            <div class="dashboard-card">

                <h3>Trip History & Earnings</h3>

                <p>
                    View completed rides and review your accepted fares.
                </p>

                <a href="trip-history.php" class="dashboard-button">
                    View Trip History
                </a>

            </div>

            <div class="dashboard-card">

                <h3>Live Location Tracking</h3>

                <p>
                    Share your GPS location and view the student's
                    location during an assigned ride.
                </p>

                <?php if ($latestTrip): ?>

                    <a
                        href="live-location.php?booking_id=<?= (int) $latestTrip['id'] ?>"
                        class="dashboard-button"
                    >
                        Open Live Tracking
                    </a>

                <?php else: ?>

                    <a href="my-trips.php" class="dashboard-button">
                        View My Trips
                    </a>

                <?php endif; ?>

            </div>

        </div>

    </section>

    <!-- Recent Completed Trips -->
    <section class="content-card">

        <h2 class="section-title">Recent Completed Trips</h2>

        <?php if (!empty($recentTrips)): ?>

            <?php foreach ($recentTrips as $trip): ?>

                <div class="recent-trip">

                    <h3>
                        Booking #<?= (int) $trip['id'] ?>
                    </h3>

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

                    <p class="accepted-fare">
                        <strong>Accepted Fare:</strong>
                        ₱<?= number_format(
                            (float) $trip['accepted_fare'],
                            2
                        ) ?>
                    </p>

                    <p>
                        <strong>Completed:</strong>

                        <?= $trip['completed_at']
                            ? e(date(
                                'M d, Y h:i A',
                                strtotime($trip['completed_at'])
                            ))
                            : 'Date unavailable' ?>
                    </p>

                </div>

            <?php endforeach; ?>

            <a href="trip-history.php" class="dashboard-button">
                View All Trip History
            </a>

        <?php else: ?>

            <p class="empty-state">
                You have no completed trips yet.
            </p>

        <?php endif; ?>

    </section>

</main>

<script>
async function updateNotificationBadge() {

    try {

        const response = await fetch(
            '../api/unread-notification-count.php',
            {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin'
            }
        );

        if (!response.ok) {
            return;
        }

        const data = await response.json();

        if (!data.success) {
            return;
        }

        const badge = document.getElementById('notificationBadge');
        const count = Number(data.unread_count) || 0;

        badge.textContent = count > 99 ? '99+' : count;
        badge.style.display = count > 0 ? 'inline-block' : 'none';

    } catch (error) {

        console.error('Unable to refresh notification count.');

    }
}

updateNotificationBadge();

setInterval(updateNotificationBadge, 5000);
</script>

</body>
</html>
