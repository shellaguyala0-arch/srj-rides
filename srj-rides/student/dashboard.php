
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT']);

date_default_timezone_set('Asia/Manila');

$studentId = (int) $_SESSION['user_id'];
$fullName = $_SESSION['full_name'] ?? 'Student';

// Get student booking statistics.
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_bookings,

        SUM(
            CASE
                WHEN status IN (
                    'AWAITING_DRIVER',
                    'DRIVER_ASSIGNED',
                    'IN_PROGRESS'
                )
                THEN 1 ELSE 0
            END
        ) AS active_bookings,

        SUM(
            CASE
                WHEN status = 'COMPLETED'
                THEN 1 ELSE 0
            END
        ) AS completed_trips,

        SUM(
            CASE
                WHEN status = 'CANCELLED'
                THEN 1 ELSE 0
            END
        ) AS cancelled_bookings

    FROM bookings
    WHERE student_id = ?
");

$statsStmt->execute([$studentId]);
$stats = $statsStmt->fetch();

// Get the latest active booking.
$activeStmt = $pdo->prepare("
    SELECT
        b.id,
        b.pickup_location,
        b.destination,
        b.pickup_time,
        b.estimated_fare,
        b.status,
        b.created_at,
        d.full_name AS driver_name
    FROM bookings b
    LEFT JOIN users d ON d.id = b.driver_id
    WHERE b.student_id = ?
      AND b.status IN (
          'AWAITING_DRIVER',
          'DRIVER_ASSIGNED',
          'IN_PROGRESS'
      )
    ORDER BY b.created_at DESC
    LIMIT 1
");

$activeStmt->execute([$studentId]);
$activeBooking = $activeStmt->fetch();

// Get the five most recent bookings.
$recentStmt = $pdo->prepare("
    SELECT
        b.id,
        b.pickup_location,
        b.destination,
        b.pickup_time,
        b.estimated_fare,
        b.status,
        b.created_at,
        d.full_name AS driver_name
    FROM bookings b
    LEFT JOIN users d ON d.id = b.driver_id
    WHERE b.student_id = ?
    ORDER BY b.created_at DESC
    LIMIT 5
");

$recentStmt->execute([$studentId]);
$recentBookings = $recentStmt->fetchAll();

$statusLabels = [
    'AWAITING_DRIVER' => 'Waiting for Driver',
    'DRIVER_ASSIGNED' => 'Driver Assigned',
    'IN_PROGRESS' => 'Ride in Progress',
    'COMPLETED' => 'Completed',
    'CANCELLED' => 'Cancelled',
    'EXPIRED' => 'Expired'
];

function studentStatusClass($status)
{
    return match ($status) {
        'DRIVER_ASSIGNED' => 'assigned',
        'IN_PROGRESS' => 'progress',
        'COMPLETED' => 'completed',
        'CANCELLED', 'EXPIRED' => 'cancelled',
        default => 'waiting'
    };
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Dashboard | SRJ RIDE</title>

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
            padding: 20px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .dashboard-header h2 {
            margin: 0 0 5px;
        }

        .dashboard-header p {
            margin: 0;
            color: #dbeafe;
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

        .dashboard-content {
            max-width: 1100px;
            margin: 30px auto;
            padding: 20px;
        }

        .welcome-card {
            background: white;
            padding: 28px;
            border-radius: 16px;
            box-shadow: 0 4px 15px #0000000d;
            margin-bottom: 25px;
        }

        .welcome-card h1 {
            margin-top: 0;
            color: #073b63;
        }

        .welcome-card p {
            color: #64748b;
            line-height: 1.6;
        }

        .primary-button {
            display: inline-block;
            background: #f5b82e;
            color: #17324d;
            padding: 13px 22px;
            border-radius: 9px;
            text-decoration: none;
            font-weight: bold;
            margin-top: 10px;
        }

        .primary-button:hover {
            background: #e6a817;
        }

        .section-title {
            color: #073b63;
            margin: 28px 0 15px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 13px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .stat-card span {
            color: #64748b;
            font-size: 13px;
        }

        .stat-card h2 {
            color: #073b63;
            margin: 10px 0 0;
            font-size: 29px;
        }

        .active-booking-card,
        .recent-card {
            background: white;
            padding: 23px;
            border-radius: 13px;
            box-shadow: 0 4px 15px #0000000d;
            margin-bottom: 20px;
        }

        .booking-info {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
            margin: 18px 0;
        }

        .booking-info span {
            display: block;
            color: #718096;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .booking-info strong {
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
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
            background: #dcfce7;
            color: #166534;
        }

        .cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        .view-button {
            display: inline-block;
            background: #075b91;
            color: white;
            padding: 10px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
            margin-top: 10px;
        }

        .view-button:hover {
            background: #073b63;
        }

        .quick-links {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .quick-link {
            background: white;
            padding: 20px;
            border-radius: 12px;
            text-decoration: none;
            color: #075374;
            font-weight: bold;
            box-shadow: 0 4px 15px #0000000d;
            transition: 0.2s;
        }

        .quick-link:hover {
            transform: translateY(-3px);
            color: #073b63;
        }

        .recent-item {
            padding: 16px 0;
            border-bottom: 1px solid #e5eaf0;
        }

        .recent-item:last-child {
            border-bottom: none;
        }

        .recent-item h3 {
            margin: 0 0 8px;
            color: #073b63;
            font-size: 16px;
        }

        .recent-item p {
            margin: 5px 0;
            color: #64748b;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .empty-state {
            text-align: center;
            padding: 25px;
            color: #718096;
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
            white-space: nowrap;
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
            gap: 10px;
            margin-left: auto;
        }

        .header-actions form {
            margin: 0;
        }

        @media (max-width: 750px) {

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .quick-links {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width: 500px) {

            .dashboard-header {
                align-items: flex-start;
            }

            .dashboard-content {
                padding: 12px;
                margin-top: 15px;
            }

            .welcome-card {
                padding: 20px;
            }

            .booking-info {
                grid-template-columns: 1fr;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-card h2 {
                font-size: 24px;
            }

        }

    </style>

</head>

<body>

<header class="dashboard-header">

    <div>
        <h2>SRJ RIDE</h2>
        <p>Student Dashboard</p>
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

    <!-- Welcome Section -->
    <section class="welcome-card">

        <h1>Welcome, <?= e($fullName) ?>!</h1>

        <p>Your ride. Your time.</p>

        <p>
            Book a ride and make your student transportation easier.
            Your ride information and updates are available here.
        </p>

        <a href="book-ride.php" class="primary-button">
            + Request a Ride
        </a>

    </section>

    <!-- Statistics -->
    <h2 class="section-title">My Ride Summary</h2>

    <section class="stats-grid">

        <div class="stat-card">
            <span>Total Bookings</span>
            <h2><?= (int) ($stats['total_bookings'] ?? 0) ?></h2>
        </div>

        <div class="stat-card">
            <span>Active Bookings</span>
            <h2><?= (int) ($stats['active_bookings'] ?? 0) ?></h2>
        </div>

        <div class="stat-card">
            <span>Completed Trips</span>
            <h2><?= (int) ($stats['completed_trips'] ?? 0) ?></h2>
        </div>

        <div class="stat-card">
            <span>Cancelled Bookings</span>
            <h2><?= (int) ($stats['cancelled_bookings'] ?? 0) ?></h2>
        </div>

    </section>

    <!-- Active Booking -->
    <h2 class="section-title">My Active Booking</h2>

    <?php if ($activeBooking): ?>

        <section class="active-booking-card">

            <h3>
                Booking #<?= (int) $activeBooking['id'] ?>
            </h3>

            <span class="status <?= e(studentStatusClass($activeBooking['status'])) ?>">
                <?= e($statusLabels[$activeBooking['status']] ?? $activeBooking['status']) ?>
            </span>

            <div class="booking-info">

                <div>
                    <span>Pickup Location</span>
                    <strong><?= e($activeBooking['pickup_location']) ?></strong>
                </div>

                <div>
                    <span>Destination</span>
                    <strong><?= e($activeBooking['destination']) ?></strong>
                </div>

                <div>
                    <span>Pickup Date and Time</span>
                    <strong>
                        <?= e(date('M d, Y h:i A', strtotime($activeBooking['pickup_time']))) ?>
                    </strong>
                </div>

                <div>
                    <span>Estimated Fare</span>
                    <strong>
                        ₱<?= number_format((float) $activeBooking['estimated_fare'], 2) ?>
                    </strong>
                </div>

                <div>
                    <span>Assigned Driver</span>
                    <strong>
                        <?= e($activeBooking['driver_name'] ?? 'Waiting for driver') ?>
                    </strong>
                </div>

            </div>

            <a
                href="booking-details.php?id=<?= (int) $activeBooking['id'] ?>"
                class="view-button"
            >
                View Booking Details
            </a>

            <?php if (in_array($activeBooking['status'], ['DRIVER_ASSIGNED', 'IN_PROGRESS'], true)): ?>

                <a
                    href="live-location.php?booking_id=<?= (int) $activeBooking['id'] ?>"
                    class="view-button"
                >
                    View Live GPS
                </a>

            <?php endif; ?>

        </section>

    <?php else: ?>

        <section class="active-booking-card empty-state">

            <h3>No Active Booking</h3>

            <p>You don't have an active ride request right now.</p>

            <a href="book-ride.php" class="primary-button">
                Book a Ride
            </a>

        </section>

    <?php endif; ?>

    <!-- Quick Actions -->
    <h2 class="section-title">Quick Actions</h2>

    <section class="quick-links">

        <a href="book-ride.php" class="quick-link">
            + Book a Ride
        </a>

        <a href="bookings.php" class="quick-link">
            My Bookings
        </a>

        <a href="trip-history.php" class="quick-link">
            My Trip History
        </a>

        <a href="notifications.php" class="quick-link">
            My Notifications
        </a>

        <?php if ($activeBooking): ?>

            <a
                href="booking-details.php?id=<?= (int) $activeBooking['id'] ?>"
                class="quick-link"
            >
                Active Booking Details
            </a>

        <?php endif; ?>

    </section>

    <!-- Recent Bookings -->
    <h2 class="section-title">Recent Bookings</h2>

    <section class="recent-card">

        <?php if (!empty($recentBookings)): ?>

            <?php foreach ($recentBookings as $recent): ?>

                <div class="recent-item">

                    <h3>
                        Booking #<?= (int) $recent['id'] ?>
                    </h3>

                    <p>
                        <strong>From:</strong>
                        <?= e($recent['pickup_location']) ?>
                    </p>

                    <p>
                        <strong>To:</strong>
                        <?= e($recent['destination']) ?>
                    </p>

                    <p>
                        <strong>Fare:</strong>
                        ₱<?= number_format((float) $recent['estimated_fare'], 2) ?>
                    </p>

                    <p>
                        <strong>Date:</strong>
                        <?= e(date('M d, Y h:i A', strtotime($recent['created_at']))) ?>
                    </p>

                    <p>
                        <strong>Status:</strong>

                        <span class="status <?= e(studentStatusClass($recent['status'])) ?>">
                            <?= e($statusLabels[$recent['status']] ?? $recent['status']) ?>
                        </span>

                    </p>

                    <a
                        href="booking-details.php?id=<?= (int) $recent['id'] ?>"
                        class="view-button"
                    >
                        View Details
                    </a>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty-state">
                <h3>No Bookings Yet</h3>
                <p>Your recent ride requests will appear here.</p>
            </div>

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

        if (!response.ok) return;

        const data = await response.json();

        if (!data.success) return;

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
