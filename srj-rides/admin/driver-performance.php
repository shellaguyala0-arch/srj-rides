
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

date_default_timezone_set('Asia/Manila');

$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

function validDriverReportDate($date): bool
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

if (!validDriverReportDate($fromDate)) {
    $fromDate = '';
}

if (!validDriverReportDate($toDate)) {
    $toDate = '';
}

$dateError = '';

if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    $dateError = 'From Date cannot be later than To Date.';
    $fromDate = '';
    $toDate = '';
}

// Use the trip completion date for completed-trip reporting.
$where = [
    "t.trip_status = 'DONE'",
    "b.status = 'COMPLETED'"
];

$params = [];

if ($fromDate !== '') {
    $where[] = 't.completed_at >= ?';
    $params[] = $fromDate . ' 00:00:00';
}

if ($toDate !== '') {
    $where[] = 't.completed_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $toDate . ' 00:00:00';
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

// Driver account statistics.
$driverStatsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total_drivers,
        COALESCE(
            SUM(dp.approval_status = 'APPROVED'),
            0
        ) AS approved_drivers,
        COALESCE(
            SUM(dp.approval_status = 'PENDING'),
            0
        ) AS pending_drivers,
        COALESCE(
            SUM(dp.approval_status = 'REJECTED'),
            0
        ) AS rejected_drivers,
        COALESCE(
            SUM(
                dp.approval_status = 'APPROVED'
                AND dp.is_available = 1
                AND u.status = 'ACTIVE'
            ),
            0
        ) AS available_drivers
    FROM driver_profiles dp
    INNER JOIN users u ON u.id = dp.user_id
");

$driverStats = $driverStatsStmt->fetch();

// Completed-trip totals for selected date range.
$totalsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS completed_trips,
        COUNT(DISTINCT b.driver_id) AS active_drivers,
        COALESCE(SUM(b.estimated_fare), 0) AS total_fares,
        COALESCE(AVG(b.estimated_fare), 0) AS average_fare
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    INNER JOIN users driver ON driver.id = b.driver_id
    INNER JOIN driver_profiles dp ON dp.user_id = driver.id
    $whereSql
");

$totalsStmt->execute($params);
$totals = $totalsStmt->fetch();

$completedTrips = (int) $totals['completed_trips'];
$activeDrivers = (int) $totals['active_drivers'];
$totalFares = (float) $totals['total_fares'];
$averageFare = (float) $totals['average_fare'];

// Per-driver performance.
$performanceStmt = $pdo->prepare("
    SELECT
        u.id AS driver_id,
        u.full_name,
        u.phone,
        u.email,
        u.status AS account_status,

        dp.plate_number,
        dp.vehicle_type,
        dp.is_available,
        dp.approval_status,

        COUNT(t.id) AS completed_trips,

        COALESCE(SUM(b.estimated_fare), 0) AS total_fares,

        COALESCE(AVG(b.estimated_fare), 0) AS average_fare,

        MAX(t.completed_at) AS last_completed_trip

    FROM users u

    INNER JOIN driver_profiles dp
        ON dp.user_id = u.id

    LEFT JOIN bookings b
        ON b.driver_id = u.id

    LEFT JOIN trips t
        ON t.booking_id = b.id
        AND t.trip_status = 'DONE'
        AND b.status = 'COMPLETED'
        " . (
            $fromDate !== ''
                ? "AND t.completed_at >= ? "
                : ""
        ) . "
        " . (
            $toDate !== ''
                ? "AND t.completed_at < DATE_ADD(?, INTERVAL 1 DAY) "
                : ""
        ) . "

    WHERE u.role = 'DRIVER'

    GROUP BY
        u.id,
        u.full_name,
        u.phone,
        u.email,
        u.status,
        dp.plate_number,
        dp.vehicle_type,
        dp.is_available,
        dp.approval_status

    ORDER BY completed_trips DESC, u.full_name ASC
");

$performanceParams = [];

if ($fromDate !== '') {
    $performanceParams[] = $fromDate . ' 00:00:00';
}

if ($toDate !== '') {
    $performanceParams[] = $toDate . ' 00:00:00';
}

$performanceStmt->execute($performanceParams);
$drivers = $performanceStmt->fetchAll();

function driverReportPeso($amount): string
{
    return '₱' . number_format((float) $amount, 2);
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

    <title>Driver Performance | SRJ RIDE</title>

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

        .page-header p {
            color: #64748b;
            margin: 0;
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
            min-width: 1200px;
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
            padding: 5px 9px;
            border-radius: 20px;
            color: white;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .fare {
            color: #237a3b;
            font-weight: 700;
            white-space: nowrap;
        }

        .print-header {
            display: none;
        }

        .empty-state {
            text-align: center;
            color: #64748b;
            padding: 35px;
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
            <h2>Driver Performance Reports</h2>
            <p>Review driver activity, completed trips, and accepted fares.</p>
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
        <h3>Driver Performance Report</h3>
        <p><?= e($period) ?></p>
        <p>Generated: <?= date('F d, Y h:i A') ?></p>
    </div>

    <div class="panel mb-4 no-print">

        <h5 class="panel-title">Filter Completed Trips</h5>

        <form method="GET" action="driver-performance.php">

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
                        href="driver-performance.php"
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

    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <h5 class="fw-bold mb-0">Driver Overview</h5>
        <span class="text-muted small">Trip period: <?= e($period) ?></span>
    </div>

    <div class="row g-3 mb-4">

        <div class="col-6 col-md-4">
            <div class="stat-card">
                <small>Total Registered Drivers</small>
                <h3><?= number_format((int) $driverStats['total_drivers']) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#16a34a;">
                <small>Approved Drivers</small>
                <h3><?= number_format((int) $driverStats['approved_drivers']) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#f59e0b;">
                <small>Pending Approval</small>
                <h3><?= number_format((int) $driverStats['pending_drivers']) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#0891b2;">
                <small>Currently Available</small>
                <h3><?= number_format((int) $driverStats['available_drivers']) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#2563eb;">
                <small>Drivers with Completed Trips</small>
                <h3><?= number_format($activeDrivers) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#64748b;">
                <small>Rejected Drivers</small>
                <h3><?= number_format((int) $driverStats['rejected_drivers']) ?></h3>
            </div>
        </div>

    </div>

    <div class="row g-3 mb-4">

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#16a34a;">
                <small>Completed Trips</small>
                <h3><?= number_format($completedTrips) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#075374;">
                <small>Total Accepted Fares</small>
                <h3><?= e(driverReportPeso($totalFares)) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#f5b82e;">
                <small>Average Accepted Fare</small>
                <h3><?= e(driverReportPeso($averageFare)) ?></h3>
            </div>
        </div>

    </div>

    <div class="panel">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h5 class="panel-title mb-1">Individual Driver Performance</h5>
                <small class="text-muted">
                    Performance is based on completed trips in the selected period.
                </small>
            </div>
        </div>

        <div class="table-responsive">

            <table class="table table-hover report-table">

                <thead>
                    <tr>
                        <th>Driver</th>
                        <th>Contact</th>
                        <th>Vehicle</th>
                        <th>Approval</th>
                        <th>Availability</th>
                        <th>Completed Trips</th>
                        <th>Total Accepted Fares</th>
                        <th>Average Fare</th>
                        <th>Last Completed Trip</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($drivers)): ?>

                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                No driver records found.
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($drivers as $driver): ?>

                        <?php

                        $approvalColor = match ($driver['approval_status']) {
                            'APPROVED' => '#16a34a',
                            'PENDING' => '#f59e0b',
                            'REJECTED' => '#dc2626',
                            default => '#64748b'
                        };

                        $availabilityLabel = (
                            $driver['approval_status'] === 'APPROVED'
                            && (int) $driver['is_available'] === 1
                            && $driver['account_status'] === 'ACTIVE'
                        ) ? 'Available' : 'Unavailable';

                        $availabilityColor = $availabilityLabel === 'Available'
                            ? '#16a34a'
                            : '#64748b';

                        ?>

                        <tr>

                            <td>
                                <strong><?= e($driver['full_name']) ?></strong>
                                <br>
                                <small class="text-muted">
                                    Driver #<?= (int) $driver['driver_id'] ?>
                                </small>
                            </td>

                            <td>
                                <?= e($driver['phone']) ?>
                                <br>
                                <small class="text-muted">
                                    <?= e($driver['email']) ?>
                                </small>
                            </td>

                            <td>
                                <?= e($driver['vehicle_type']) ?>
                                <br>
                                <small class="text-muted">
                                    <?= e($driver['plate_number']) ?>
                                </small>
                            </td>

                            <td>
                                <span
                                    class="status-badge"
                                    style="background:<?= e($approvalColor) ?>;"
                                >
                                    <?= e($driver['approval_status']) ?>
                                </span>
                            </td>

                            <td>
                                <span
                                    class="status-badge"
                                    style="background:<?= e($availabilityColor) ?>;"
                                >
                                    <?= e($availabilityLabel) ?>
                                </span>
                            </td>

                            <td class="fw-bold">
                                <?= number_format((int) $driver['completed_trips']) ?>
                            </td>

                            <td class="fare">
                                <?= e(driverReportPeso($driver['total_fares'])) ?>
                            </td>

                            <td>
                                <?= e(driverReportPeso($driver['average_fare'])) ?>
                            </td>

                            <td>
                                <?= $driver['last_completed_trip']
                                    ? e(date('M d, Y h:i A', strtotime($driver['last_completed_trip'])))
                                    : '—' ?>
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
                Driver account statistics show current registration,
                approval, and availability information.
            </li>

            <li class="mb-2">
                Completed trip statistics use trip status DONE and
                booking status COMPLETED.
            </li>

            <li class="mb-2">
                Driver fare totals use the accepted student-proposed fare
                stored in bookings.estimated_fare.
            </li>

            <li>
                Date filters apply to the trip completion date, not the
                driver's registration date.
            </li>

        </ul>

    </div>

</div>

</body>
</html>
