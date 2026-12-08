
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

$fullName = $_SESSION['full_name'] ?? 'Administrator';

// Student statistics
$studentStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'ACTIVE') AS active,
        SUM(status = 'PENDING') AS pending
    FROM users
    WHERE role = 'STUDENT'
");

$students = $studentStmt->fetch();

// Driver statistics
$driverStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(dp.approval_status = 'APPROVED') AS approved,
        SUM(dp.approval_status = 'PENDING') AS pending,
        SUM(dp.approval_status = 'REJECTED') AS rejected
    FROM users u
    INNER JOIN driver_profiles dp ON dp.user_id = u.id
    WHERE u.role = 'DRIVER'
");

$drivers = $driverStmt->fetch();

// Booking statistics
$bookingStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'AWAITING_DRIVER') AS awaiting,
        SUM(status = 'DRIVER_ASSIGNED') AS assigned,
        SUM(status = 'IN_PROGRESS') AS in_progress,
        SUM(status = 'COMPLETED') AS completed,
        SUM(status = 'CANCELLED') AS cancelled,
        SUM(status = 'EXPIRED') AS expired
    FROM bookings
");

$bookings = $bookingStmt->fetch();

// Recent bookings
$recentStmt = $pdo->query("
    SELECT
        b.id,
        b.pickup_location,
        b.destination,
        b.status,
        b.created_at,
        student.full_name AS student_name,
        driver.full_name AS driver_name
    FROM bookings b
    INNER JOIN users student ON student.id = b.student_id
    LEFT JOIN users driver ON driver.id = b.driver_id
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 5
");

$recentBookings = $recentStmt->fetchAll();

function admin_status_label(string $status): string
{
    return ucwords(strtolower(str_replace('_', ' ', $status)));
}

function admin_status_class(string $status): string
{
    return match ($status) {
        'AWAITING_DRIVER' => 'waiting',
        'DRIVER_ASSIGNED' => 'assigned',
        'IN_PROGRESS' => 'progress',
        'COMPLETED' => 'completed',
        'CANCELLED', 'EXPIRED' => 'cancelled',
        default => 'waiting'
    };
}

function admin_date($value): string
{
    if (empty($value)) {
        return 'Not available';
    }

    try {
        return (new DateTime($value))->format('M d, Y h:i A');
    } catch (Throwable $e) {
        return 'Not available';
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | SRJ RIDE</title>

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

        .sidebar {
            position: fixed;
            width: 220px;
            height: 100vh;
            background: #073b63;
            color: white;
            padding: 25px 18px;
            box-sizing: border-box;
            z-index: 10;
        }

        .sidebar h2 {
            margin-bottom: 35px;
        }

        .sidebar a {
            display: block;
            color: white;
            text-decoration: none;
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 8px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #15577e;
        }

        .main-content {
            margin-left: 220px;
            padding: 35px;
        }

        .welcome-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px #0000000d;
            margin-bottom: 25px;
        }

        .welcome-card h1 {
            margin-top: 0;
            margin-bottom: 10px;
        }

        .welcome-card p {
            color: #718096;
            margin-bottom: 5px;
        }

        .section-title {
            margin: 28px 0 15px;
            font-size: 19px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 17px;
        }

        .stat-card {
            background: white;
            padding: 21px;
            border-radius: 13px;
            box-shadow: 0 4px 15px #0000000d;
            border-left: 4px solid #0b537c;
        }

        .stat-card.yellow {
            border-left-color: #f5b82e;
        }

        .stat-card.green {
            border-left-color: #16a36a;
        }

        .stat-card.red {
            border-left-color: #dc5353;
        }

        .stat-card span {
            display: block;
            color: #718096;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .stat-card strong {
            font-size: 29px;
            color: #17324d;
        }

        .stat-card a {
            display: inline-block;
            margin-top: 12px;
            color: #0b537c;
            font-size: 12px;
            font-weight: bold;
            text-decoration: none;
        }

        .recent-card {
            background: white;
            padding: 22px;
            border-radius: 13px;
            box-shadow: 0 4px 15px #0000000d;
            margin-top: 25px;
        }

        .recent-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .recent-header h2 {
            margin: 0;
            font-size: 19px;
        }

        .view-all {
            color: #0b537c;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 700px;
            border-collapse: collapse;
        }

        th, td {
            padding: 13px 10px;
            border-bottom: 1px solid #edf1f6;
            text-align: left;
            font-size: 13px;
        }

        th {
            color: #718096;
            font-size: 11px;
            text-transform: uppercase;
        }

        .status {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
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
            background: #e0e7ff;
            color: #4338ca;
        }

        .completed {
            background: #dcfce7;
            color: #166534;
        }

        .cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        .empty {
            padding: 25px;
            text-align: center;
            color: #718096;
        }

        .logout-button {
            width: 100%;
            background: #f5b82e;
            color: #17324d;
            border: none;
            padding: 11px 15px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            margin-top: 15px;
        }

        @media (max-width: 1050px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 600px) {
            .sidebar {
                position: static;
                width: 100%;
                height: auto;
            }

            .sidebar h2 {
                margin-bottom: 15px;
            }

            .main-content {
                margin-left: 0;
                padding: 20px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-card strong {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">

    <h2>SRJ RIDE</h2>

    <a href="dashboard.php" class="active">Dashboard</a>
    <a href="drivers.php">Manage Drivers</a>
    <a href="bookings.php">Manage Bookings</a>
    <a href="live-monitor.php">Live Ride Monitoring</a>
    <a href="activity-logs.php">Activity Logs</a>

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

</aside>

<main class="main-content">

    <section class="welcome-card">
        <h1>Welcome, <?= e($fullName) ?>!</h1>
        <p>SRJ RIDE Administration Dashboard</p>
        <p>Monitor students, drivers, bookings, and ride activities.</p>
    </section>

    <h2 class="section-title">User Overview</h2>

    <div class="stats-grid">

        <div class="stat-card">
            <span>Total Students</span>
            <strong><?= number_format((int) ($students['total'] ?? 0)) ?></strong>
        </div>

        <div class="stat-card green">
            <span>Active Students</span>
            <strong><?= number_format((int) ($students['active'] ?? 0)) ?></strong>
        </div>

        <div class="stat-card">
            <span>Total Drivers</span>
            <strong><?= number_format((int) ($drivers['total'] ?? 0)) ?></strong>
            <a href="drivers.php">Manage Drivers →</a>
        </div>

        <div class="stat-card green">
            <span>Approved Drivers</span>
            <strong><?= number_format((int) ($drivers['approved'] ?? 0)) ?></strong>
        </div>

        <div class="stat-card yellow">
            <span>Pending Driver Applications</span>
            <strong><?= number_format((int) ($drivers['pending'] ?? 0)) ?></strong>
            <a href="drivers.php?status=PENDING">Review Applications →</a>
        </div>

        <div class="stat-card red">
            <span>Rejected Drivers</span>
            <strong><?= number_format((int) ($drivers['rejected'] ?? 0)) ?></strong>
        </div>

    </div>

    <h2 class="section-title">Booking Overview</h2>

    <div class="stats-grid">

        <div class="stat-card">
            <span>Total Bookings</span>
            <strong><?= number_format((int) ($bookings['total'] ?? 0)) ?></strong>
            <a href="bookings.php">View Bookings →</a>
        </div>

        <div class="stat-card yellow">
            <span>Awaiting Driver</span>
            <strong><?= number_format((int) ($bookings['awaiting'] ?? 0)) ?></strong>
        </div>

        <div class="stat-card">
            <span>Driver Assigned</span>
            <strong><?= number_format((int) ($bookings['assigned'] ?? 0)) ?></strong>
        </div>

        <div class="stat-card yellow">
            <span>Active Rides</span>
            <strong><?= number_format((int) ($bookings['in_progress'] ?? 0)) ?></strong>
        </div>

        <div class="stat-card green">
            <span>Completed Rides</span>
            <strong><?= number_format((int) ($bookings['completed'] ?? 0)) ?></strong>
        </div>

        <div class="stat-card red">
            <span>Cancelled Bookings</span>
            <strong><?= number_format((int) ($bookings['cancelled'] ?? 0)) ?></strong>
        </div>

        <div class="stat-card red">
            <span>Expired Bookings</span>
            <strong><?= number_format((int) ($bookings['expired'] ?? 0)) ?></strong>
        </div>

    </div>

    <section class="recent-card">

        <div class="recent-header">
            <h2>Recent Bookings</h2>
            <a href="bookings.php" class="view-all">View All →</a>
        </div>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Student</th>
                        <th>Pickup</th>
                        <th>Destination</th>
                        <th>Driver</th>
                        <th>Status</th>
                        <th>Date Created</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$recentBookings): ?>

                    <tr>
                        <td colspan="7" class="empty">
                            No bookings available yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($recentBookings as $booking): ?>

                        <tr>
                            <td>#<?= (int) $booking['id'] ?></td>

                            <td><?= e($booking['student_name']) ?></td>

                            <td><?= e($booking['pickup_location']) ?></td>

                            <td><?= e($booking['destination']) ?></td>

                            <td>
                                <?= e($booking['driver_name'] ?? 'Not assigned') ?>
                            </td>

                            <td>
                                <span class="status <?= e(admin_status_class($booking['status'])) ?>">
                                    <?= e(admin_status_label($booking['status'])) ?>
                                </span>
                            </td>

                            <td><?= e(admin_date($booking['created_at'])) ?></td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

    </section>

</main>

</body>
</html>
