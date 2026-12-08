
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

date_default_timezone_set('Asia/Manila');

$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

function validTripReportDate($date): bool
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

if (!validTripReportDate($fromDate)) {
    $fromDate = '';
}

if (!validTripReportDate($toDate)) {
    $toDate = '';
}

$dateError = '';

if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    $dateError = 'From Date cannot be later than To Date.';
    $fromDate = '';
    $toDate = '';
}

// Trip activity date: completion date for completed trips,
// otherwise start date, falling back to trip creation date.
$activityDate = 'COALESCE(t.completed_at, t.started_at, t.created_at)';

$where = [];
$params = [];

if ($fromDate !== '') {
    $where[] = "$activityDate >= ?";
    $params[] = $fromDate . ' 00:00:00';
}

if ($toDate !== '') {
    $where[] = "$activityDate < DATE_ADD(?, INTERVAL 1 DAY)";
    $params[] = $toDate . ' 00:00:00';
}

$whereSql = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

$tripStatuses = [
    'ACCEPTED' => 'Accepted',
    'TO_PICKUP' => 'Heading to Pickup',
    'DRIVER_ARRIVED' => 'Driver Arrived',
    'ON_TRIP' => 'On Trip',
    'DONE' => 'Completed'
];

$statusColors = [
    'ACCEPTED' => '#64748b',
    'TO_PICKUP' => '#2563eb',
    'DRIVER_ARRIVED' => '#f59e0b',
    'ON_TRIP' => '#0891b2',
    'DONE' => '#16a34a'
];

// Overall trip statistics.
$summaryStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_trips,
        COALESCE(SUM(t.trip_status = 'ACCEPTED'), 0) AS accepted,
        COALESCE(SUM(t.trip_status = 'TO_PICKUP'), 0) AS to_pickup,
        COALESCE(SUM(t.trip_status = 'DRIVER_ARRIVED'), 0) AS arrived,
        COALESCE(SUM(t.trip_status = 'ON_TRIP'), 0) AS ongoing,
        COALESCE(SUM(t.trip_status = 'DONE'), 0) AS completed,

        COALESCE(
            SUM(
                CASE
                    WHEN t.trip_status = 'DONE'
                    THEN b.estimated_fare
                    ELSE 0
                END
            ),
            0
        ) AS completed_fares,

        COALESCE(
            AVG(
                CASE
                    WHEN t.trip_status = 'DONE'
                         AND t.started_at IS NOT NULL
                         AND t.completed_at IS NOT NULL
                    THEN TIMESTAMPDIFF(
                        MINUTE,
                        t.started_at,
                        t.completed_at
                    )
                    ELSE NULL
                END
            ),
            0
        ) AS average_duration

    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id

    $whereSql
");

$summaryStmt->execute($params);
$summary = $summaryStmt->fetch();

$totalTrips = (int) $summary['total_trips'];
$completedTrips = (int) $summary['completed'];
$completedFares = (float) $summary['completed_fares'];
$averageDuration = (float) $summary['average_duration'];

$completionRate = $totalTrips > 0
    ? ($completedTrips / $totalTrips) * 100
    : 0;

// Detailed trip records.
$tripStmt = $pdo->prepare("
    SELECT
        t.id AS trip_id,
        t.booking_id,
        t.trip_status,
        t.started_at,
        t.completed_at,

        TIMESTAMPDIFF(
            MINUTE,
            t.started_at,
            t.completed_at
        ) AS duration_minutes,

        b.pickup_location,
        b.destination,
        b.pickup_time,
        b.estimated_fare,
        b.status AS booking_status,

        student.full_name AS student_name,
        student.phone AS student_phone,

        driver.full_name AS driver_name,
        driver.phone AS driver_phone

    FROM trips t

    INNER JOIN bookings b
        ON b.id = t.booking_id

    INNER JOIN users student
        ON student.id = b.student_id

    LEFT JOIN users driver
        ON driver.id = b.driver_id

    $whereSql

    ORDER BY
        COALESCE(t.completed_at, t.started_at, t.created_at) DESC,
        t.id DESC

    LIMIT 200
");

$tripStmt->execute($params);
$trips = $tripStmt->fetchAll();

function tripReportPeso($amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function tripReportDuration($minutes): string
{
    if ($minutes === null || $minutes === '') {
        return '—';
    }

    $minutes = (int) $minutes;

    if ($minutes < 0) {
        return '—';
    }

    $hours = intdiv($minutes, 60);
    $remainingMinutes = $minutes % 60;

    if ($hours > 0) {
        return $hours . ' hr ' . $remainingMinutes . ' min';
    }

    return $remainingMinutes . ' min';
}

$period = 'All Trip Dates';

if ($fromDate !== '' && $toDate !== '') {
    $period = date('M d, Y', strtotime($fromDate))
        . ' – ' . date('M d, Y', strtotime($toDate));
} elseif ($fromDate !== '') {
    $period = 'From ' . date('M d, Y', strtotime($fromDate));
} elseif ($toDate !== '') {
    $period = 'Until ' . date('M d, Y', strtotime($toDate));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Trip Reports | SRJ RIDE</title>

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
        }

        .page-container {
            max-width: 1550px;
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
        }

        .page-header p,
        .period {
            color: #64748b;
        }

        .nav-button {
            display: inline-block;
            background: #075374;
            color: white;
            text-decoration: none;
            padding: 10px 16px;
            border-radius: 8px;
        }

        .nav-button:hover {
            background: #004b69;
            color: white;
        }

        .panel,
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .panel-title {
            color: #073b63;
            font-weight: 700;
            margin-bottom: 18px;
        }

        .stat-card {
            height: 100%;
            border-left: 4px solid #075374;
        }

        .stat-card small {
            color: #64748b;
        }

        .stat-card h3 {
            font-size: 24px;
            font-weight: 700;
            margin: 8px 0 0;
        }

        .report-table {
            min-width: 1350px;
            vertical-align: middle;
        }

        .report-table th {
            background: #f1f5f9;
            color: #475569;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
            padding: 13px;
        }

        .report-table td {
            font-size: 13px;
            padding: 13px;
        }

        .status-badge {
            display: inline-block;
            color: white;
            font-size: 11px;
            font-weight: 700;
            padding: 6px 9px;
            border-radius: 20px;
            white-space: nowrap;
        }

        .fare {
            font-weight: 700;
            color: #237a3b;
            white-space: nowrap;
        }

        .route-text {
            min-width: 180px;
            max-width: 260px;
        }

        .route-text div {
            margin-bottom: 5px;
        }

        .route-text small {
            color: #64748b;
        }

        .empty-state {
            text-align: center;
            color: #64748b;
            padding: 35px;
        }

        .print-header {
            display: none;
        }

        @media print {

            body {
                background: white;
            }

            .page-container {
                max-width: 100%;
                margin: 0;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }

            .panel,
            .stat-card {
                box-shadow: none;
                border: 1px solid #ddd;
                break-inside: avoid;
            }

            .print-header {
                display: block;
                text-align: center;
                margin-bottom: 25px;
            }

            .table-responsive {
                overflow: visible !important;
            }

            .report-table {
                min-width: 0;
                width: 100%;
            }

            .report-table th,
            .report-table td {
                font-size: 9px;
                padding: 6px;
            }
        }

        @media (max-width: 600px) {

            .page-container {
                margin: 20px auto;
                padding: 0 12px;
            }

            .panel,
            .stat-card {
                padding: 16px;
            }

            .page-header h2 {
                font-size: 23px;
            }
        }

    </style>

</head>

<body>

<div class="page-container">

    <div class="page-header no-print">

        <div>
            <h2>Trip and Completion Reports</h2>
            <p>Monitor trip progress, completed rides, and accepted fares.</p>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <a href="reports.php" class="nav-button">
                ← Reports Dashboard
            </a>

            <a href="dashboard.php" class="nav-button">
                Admin Home
            </a>
        </div>

    </div>

    <div class="print-header">
        <h2>SRJ RIDE</h2>
        <h3>Trip and Completion Report</h3>
        <p><?= e($period) ?></p>
        <p>Generated: <?= date('F d, Y h:i A') ?></p>
    </div>

    <div class="panel mb-4 no-print">

        <h5 class="panel-title">Filter Trip Activity</h5>

        <form method="GET" action="trip-reports.php">

            <div class="row g-3">

                <div class="col-md-5">
                    <label class="form-label">From Date</label>
                    <input
                        type="date"
                        name="from_date"
                        class="form-control"
                        value="<?= e($fromDate) ?>"
                    >
                </div>

                <div class="col-md-5">
                    <label class="form-label">To Date</label>
                    <input
                        type="date"
                        name="to_date"
                        class="form-control"
                        value="<?= e($toDate) ?>"
                    >
                </div>

                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">
                        Apply
                    </button>
                </div>

                <div class="col-12 d-flex gap-2">
                    <a
                        href="trip-reports.php"
                        class="btn btn-outline-secondary"
                    >
                        Reset
                    </a>

                    <button
                        type="button"
                        class="btn btn-success"
                        onclick="window.print()"
                    >
                        Print Report
                    </button>
                </div>

            </div>

            <?php if ($dateError !== ''): ?>
                <div class="text-danger small mt-3">
                    <?= e($dateError) ?>
                </div>
            <?php endif; ?>

        </form>

    </div>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h5 class="fw-bold mb-0">Trip Overview</h5>
        <span class="period">Period: <?= e($period) ?></span>
    </div>

    <div class="row g-3 mb-4">

        <div class="col-6 col-md-4">
            <div class="stat-card">
                <small>Total Trips</small>
                <h3><?= number_format($totalTrips) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#16a34a;">
                <small>Completed Trips</small>
                <h3><?= number_format($completedTrips) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#f5b82e;">
                <small>Completion Rate</small>
                <h3><?= number_format($completionRate, 1) ?>%</h3>
            </div>
        </div>

        <div class="col-6 col-md-6">
            <div class="stat-card" style="border-left-color:#0891b2;">
                <small>Total Completed Fares</small>
                <h3>₱<?= number_format($completedFares, 2) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-6">
            <div class="stat-card" style="border-left-color:#2563eb;">
                <small>Average Completed Trip Duration</small>
                <h3><?= e(tripReportDuration($averageDuration)) ?></h3>
            </div>
        </div>

    </div>

    <div class="panel mb-4">

        <h5 class="panel-title">Trip Status Summary</h5>

        <div class="row g-3">

            <?php foreach ($tripStatuses as $status => $label): ?>

                <?php
                $key = match ($status) {
                    'ACCEPTED' => 'accepted',
                    'TO_PICKUP' => 'to_pickup',
                    'DRIVER_ARRIVED' => 'arrived',
                    'ON_TRIP' => 'ongoing',
                    'DONE' => 'completed'
                };

                $count = (int) $summary[$key];
                ?>

                <div class="col-6 col-md-4 col-lg-3">

                    <div class="stat-card" style="border-left-color:<?= e($statusColors[$status]) ?>;">

                        <small><?= e($label) ?></small>

                        <h3><?= number_format($count) ?></h3>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    </div>

    <div class="panel">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

            <div>
                <h5 class="panel-title mb-1">Trip Records</h5>
                <small class="text-muted">
                    Showing up to 200 records, ordered by latest trip activity.
                </small>
            </div>

        </div>

        <div class="table-responsive">

            <table class="table table-hover report-table">

                <thead>
                    <tr>
                        <th>Trip ID</th>
                        <th>Booking ID</th>
                        <th>Student</th>
                        <th>Driver</th>
                        <th>Route</th>
                        <th>Trip Status</th>
                        <th>Started</th>
                        <th>Completed</th>
                        <th>Duration</th>
                        <th>Accepted Fare</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($trips)): ?>

                    <tr>
                        <td colspan="10">
                            <div class="empty-state">
                                No trip records found for this period.
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($trips as $trip): ?>

                        <?php
                        $status = $trip['trip_status'];
                        $statusLabel = $tripStatuses[$status] ?? $status;
                        $statusColor = $statusColors[$status] ?? '#64748b';
                        ?>

                        <tr>

                            <td class="fw-bold">
                                #<?= (int) $trip['trip_id'] ?>
                            </td>

                            <td>
                                #<?= (int) $trip['booking_id'] ?>
                            </td>

                            <td>
                                <strong><?= e($trip['student_name']) ?></strong>
                                <br>
                                <small class="text-muted">
                                    <?= e($trip['student_phone']) ?>
                                </small>
                            </td>

                            <td>
                                <?php if (!empty($trip['driver_name'])): ?>
                                    <strong><?= e($trip['driver_name']) ?></strong>
                                    <br>
                                    <small class="text-muted">
                                        <?= e($trip['driver_phone']) ?>
                                    </small>
                                <?php else: ?>
                                    <span class="text-muted">Not available</span>
                                <?php endif; ?>
                            </td>

                            <td class="route-text">
                                <div>
                                    <small>Pickup</small><br>
                                    <?= e($trip['pickup_location']) ?>
                                </div>

                                <div>
                                    <small>Destination</small><br>
                                    <?= e($trip['destination']) ?>
                                </div>
                            </td>

                            <td>
                                <span
                                    class="status-badge"
                                    style="background:<?= e($statusColor) ?>;"
                                >
                                    <?= e($statusLabel) ?>
                                </span>
                            </td>

                            <td>
                                <?= $trip['started_at']
                                    ? e(date('M d, Y h:i A', strtotime($trip['started_at'])))
                                    : '—' ?>
                            </td>

                            <td>
                                <?= $trip['completed_at']
                                    ? e(date('M d, Y h:i A', strtotime($trip['completed_at'])))
                                    : '—' ?>
                            </td>

                            <td>
                                <?= e(tripReportDuration($trip['duration_minutes'])) ?>
                            </td>

                            <td class="fare">
                                <?= e(tripReportPeso($trip['estimated_fare'])) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <div class="panel mt-4">

        <h5 class="panel-title">Report Information</h5>

        <ul class="mb-0">

            <li class="mb-2">
                Trip activity dates use completion date, then start date,
                then trip creation date as a fallback.
            </li>

            <li class="mb-2">
                Completed trips are identified by trip status DONE.
            </li>

            <li class="mb-2">
                Completed fares use the accepted fare stored in
                <code>bookings.estimated_fare</code>.
            </li>

            <li>
                Average duration uses trips with both start and completion
                timestamps.
            </li>

        </ul>

    </div>

</div>

</body>
</html>
