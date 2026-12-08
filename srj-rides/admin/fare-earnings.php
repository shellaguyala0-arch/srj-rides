
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

date_default_timezone_set('Asia/Manila');

$pdo = $GLOBALS['pdo'];

$fromDate = trim($_GET['from'] ?? '');
$toDate = trim($_GET['to'] ?? '');

$errors = [];

function validReportDate(string $date): bool
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false
        && $parsed->format('Y-m-d') === $date;
}

if (!validReportDate($fromDate)) {
    $errors[] = 'The From Date is invalid.';
    $fromDate = '';
}

if (!validReportDate($toDate)) {
    $errors[] = 'The To Date is invalid.';
    $toDate = '';
}

if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    $errors[] = 'The From Date cannot be later than the To Date.';
    $fromDate = '';
    $toDate = '';
}

/*
|--------------------------------------------------------------------------
| Date filter
|--------------------------------------------------------------------------
| Reports include completed trips only.
| The date range is based on trips.completed_at.
*/

$where = [
    "t.trip_status = 'DONE'",
    "b.status = 'COMPLETED'",
    "t.completed_at IS NOT NULL"
];

$params = [];

if ($fromDate !== '') {
    $where[] = 't.completed_at >= ?';
    $params[] = $fromDate . ' 00:00:00';
}

if ($toDate !== '') {
    $where[] = 't.completed_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $toDate;
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

/*
|--------------------------------------------------------------------------
| Summary statistics
|--------------------------------------------------------------------------
*/

$summaryStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS completed_trips,
        COUNT(DISTINCT b.driver_id) AS drivers_with_trips,
        COUNT(DISTINCT b.student_id) AS students_with_trips,
        COALESCE(SUM(b.estimated_fare), 0) AS total_accepted_fares,
        COALESCE(AVG(b.estimated_fare), 0) AS average_accepted_fare,
        COALESCE(MIN(b.estimated_fare), 0) AS lowest_accepted_fare,
        COALESCE(MAX(b.estimated_fare), 0) AS highest_accepted_fare
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    $whereSql
");

$summaryStmt->execute($params);
$summary = $summaryStmt->fetch();

/*
|--------------------------------------------------------------------------
| Monthly earnings
|--------------------------------------------------------------------------
*/

$monthlyStmt = $pdo->prepare("
    SELECT
        DATE_FORMAT(t.completed_at, '%Y-%m') AS month_key,
        DATE_FORMAT(t.completed_at, '%M %Y') AS month_label,
        COUNT(*) AS completed_trips,
        COALESCE(SUM(b.estimated_fare), 0) AS total_fares,
        COALESCE(AVG(b.estimated_fare), 0) AS average_fare
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    $whereSql
    GROUP BY DATE_FORMAT(t.completed_at, '%Y-%m')
    ORDER BY month_key DESC
");

$monthlyStmt->execute($params);
$monthlyReports = $monthlyStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Driver earnings
|--------------------------------------------------------------------------
*/

$driverStmt = $pdo->prepare("
    SELECT
        d.id AS driver_id,
        d.full_name,
        d.phone,
        dp.vehicle_type,
        dp.plate_number,
        COUNT(*) AS completed_trips,
        COALESCE(SUM(b.estimated_fare), 0) AS total_fares,
        COALESCE(AVG(b.estimated_fare), 0) AS average_fare,
        MAX(t.completed_at) AS last_completed_trip
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    INNER JOIN users d ON d.id = b.driver_id
    LEFT JOIN driver_profiles dp ON dp.user_id = d.id
    $whereSql
    GROUP BY
        d.id,
        d.full_name,
        d.phone,
        dp.vehicle_type,
        dp.plate_number
    ORDER BY total_fares DESC, completed_trips DESC
");

$driverStmt->execute($params);
$driverReports = $driverStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Completed trip fare details
|--------------------------------------------------------------------------
*/

$detailsStmt = $pdo->prepare("
    SELECT
        t.id AS trip_id,
        t.completed_at,
        b.id AS booking_id,
        b.pickup_location,
        b.destination,
        b.estimated_fare AS accepted_fare,
        s.full_name AS student_name,
        d.full_name AS driver_name
    FROM trips t
    INNER JOIN bookings b ON b.id = t.booking_id
    INNER JOIN users s ON s.id = b.student_id
    INNER JOIN users d ON d.id = b.driver_id
    $whereSql
    ORDER BY t.completed_at DESC
    LIMIT 200
");

$detailsStmt->execute($params);
$tripDetails = $detailsStmt->fetchAll();

$totalFares = (float) ($summary['total_accepted_fares'] ?? 0);
$completedTrips = (int) ($summary['completed_trips'] ?? 0);
$averageFare = (float) ($summary['average_accepted_fare'] ?? 0);

$filterDescription = 'All dates';

if ($fromDate !== '' || $toDate !== '') {
    $filterDescription =
        ($fromDate !== '' ? $fromDate : 'Beginning')
        . ' to '
        . ($toDate !== '' ? $toDate : 'Present');
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fare and Earnings Reports | SRJ RIDE</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f4f7fb;
            color: #243447;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1450px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        h1 {
            color: #073b63;
            margin: 0 0 7px;
            font-size: 27px;
        }

        h2 {
            color: #073b63;
            font-size: 19px;
            margin: 0 0 16px;
        }

        .subtitle {
            color: #64748b;
            margin: 0;
            font-size: 14px;
        }

        .actions {
            display: flex;
            gap: 9px;
            flex-wrap: wrap;
        }

        .button {
            display: inline-block;
            padding: 10px 15px;
            border: none;
            border-radius: 7px;
            background: #075374;
            color: white;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
        }

        .button.secondary {
            background: #64748b;
        }

        .button.gold {
            background: #e5a900;
            color: #17212b;
        }

        .filter-card,
        .section-card {
            background: white;
            border-radius: 11px;
            padding: 21px;
            margin-bottom: 22px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.045);
        }

        .filter-form {
            display: flex;
            align-items: end;
            gap: 13px;
            flex-wrap: wrap;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        label {
            font-size: 13px;
            font-weight: bold;
            color: #475569;
        }

        input[type="date"] {
            padding: 10px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            min-width: 190px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 22px;
        }

        .stat-card {
            background: white;
            border-radius: 11px;
            padding: 20px;
            border-left: 4px solid #075374;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.045);
        }

        .stat-label {
            color: #64748b;
            font-size: 13px;
            margin-bottom: 10px;
        }

        .stat-value {
            color: #073b63;
            font-size: 25px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .stat-note {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 7px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th,
        td {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            font-size: 13px;
            vertical-align: top;
        }

        th {
            background: #f1f5f9;
            color: #334155;
            font-weight: bold;
            white-space: nowrap;
        }

        td {
            color: #475569;
        }

        .amount {
            font-weight: bold;
            color: #075374;
            white-space: nowrap;
        }

        .empty {
            text-align: center;
            padding: 25px;
            color: #64748b;
        }

        .notice {
            background: #fff8e1;
            color: #765500;
            border: 1px solid #f3df9c;
            border-radius: 8px;
            padding: 13px 15px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            border-radius: 8px;
            padding: 12px 15px;
            margin-bottom: 15px;
        }

        .report-meta {
            color: #64748b;
            font-size: 13px;
            margin-bottom: 15px;
        }

        .footer-note {
            color: #64748b;
            font-size: 12px;
            margin-top: 12px;
        }

        @media (max-width: 950px) {
            .stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 550px) {
            body {
                padding: 14px;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .stat-value {
                font-size: 22px;
            }

            input[type="date"] {
                width: 100%;
                min-width: 0;
            }

            .form-group {
                width: 100%;
            }

            .filter-form .button {
                flex: 1;
                text-align: center;
            }
        }

        @media print {
            body {
                background: white;
                padding: 0;
                color: black;
            }

            .container {
                max-width: none;
            }

            .no-print,
            .filter-card {
                display: none !important;
            }

            .section-card,
            .stat-card {
                box-shadow: none;
                border: 1px solid #ddd;
                break-inside: avoid;
            }

            .stats {
                grid-template-columns: repeat(4, 1fr);
            }

            table {
                min-width: 0;
            }

            th,
            td {
                font-size: 10px;
                padding: 7px;
            }

            h1,
            h2,
            .stat-value {
                color: black;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <div>
            <h1>Fare and Earnings Reports</h1>
            <p class="subtitle">
                Completed-trip fare summaries and driver earnings
            </p>
        </div>

        <div class="actions no-print">
            <a href="reports.php" class="button secondary">
                Back to Reports
            </a>

            <button type="button" class="button gold" onclick="window.print()">
                Print Report
            </button>
        </div>
    </div>

    <?php foreach ($errors as $error): ?>
        <div class="error">
            <?= e($error) ?>
        </div>
    <?php endforeach; ?>

    <div class="filter-card no-print">
        <h2>Filter Report Period</h2>

        <form method="GET" class="filter-form">

            <div class="form-group">
                <label for="from">From Date</label>
                <input
                    type="date"
                    id="from"
                    name="from"
                    value="<?= e($fromDate) ?>"
                >
            </div>

            <div class="form-group">
                <label for="to">To Date</label>
                <input
                    type="date"
                    id="to"
                    name="to"
                    value="<?= e($toDate) ?>"
                >
            </div>

            <button type="submit" class="button">
                Apply Filter
            </button>

            <a href="fare-earnings.php" class="button secondary">
                Clear Filter
            </a>

        </form>
    </div>

    <div class="report-meta">
        Report period: <strong><?= e($filterDescription) ?></strong>
        <br>
        Generated: <?= date('F d, Y h:i A') ?>
    </div>

    <div class="notice">
        <strong>Fare calculation:</strong>
        Earnings in this report use the accepted fare stored in
        <code>bookings.estimated_fare</code>.
        Only trips marked DONE with a COMPLETED booking are included.
        The report does not use actual_fare.
    </div>

    <div class="stats">

        <div class="stat-card">
            <div class="stat-label">Total Accepted Fares</div>
            <div class="stat-value">
                ₱<?= number_format($totalFares, 2) ?>
            </div>
            <div class="stat-note">Completed trips only</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Completed Trips</div>
            <div class="stat-value">
                <?= number_format($completedTrips) ?>
            </div>
            <div class="stat-note">Within selected period</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Average Accepted Fare</div>
            <div class="stat-value">
                ₱<?= number_format($averageFare, 2) ?>
            </div>
            <div class="stat-note">Average fare per completed trip</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Drivers with Completed Trips</div>
            <div class="stat-value">
                <?= number_format((int) ($summary['drivers_with_trips'] ?? 0)) ?>
            </div>
            <div class="stat-note">Unique drivers</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Students with Completed Trips</div>
            <div class="stat-value">
                <?= number_format((int) ($summary['students_with_trips'] ?? 0)) ?>
            </div>
            <div class="stat-note">Unique students</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Lowest Accepted Fare</div>
            <div class="stat-value">
                ₱<?= number_format((float) ($summary['lowest_accepted_fare'] ?? 0), 2) ?>
            </div>
            <div class="stat-note">Completed trips only</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Highest Accepted Fare</div>
            <div class="stat-value">
                ₱<?= number_format((float) ($summary['highest_accepted_fare'] ?? 0), 2) ?>
            </div>
            <div class="stat-note">Completed trips only</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Report Period</div>
            <div class="stat-value" style="font-size: 18px;">
                <?= e($filterDescription) ?>
            </div>
            <div class="stat-note">Based on trip completion date</div>
        </div>

    </div>

    <!-- Monthly earnings -->

    <div class="section-card">
        <h2>Monthly Accepted Fare Summary</h2>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Completed Trips</th>
                        <th>Total Accepted Fares</th>
                        <th>Average Fare</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($monthlyReports)): ?>
                        <tr>
                            <td colspan="4" class="empty">
                                No monthly earnings records found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($monthlyReports as $month): ?>
                            <tr>
                                <td><?= e($month['month_label']) ?></td>

                                <td>
                                    <?= number_format((int) $month['completed_trips']) ?>
                                </td>

                                <td class="amount">
                                    ₱<?= number_format((float) $month['total_fares'], 2) ?>
                                </td>

                                <td>
                                    ₱<?= number_format((float) $month['average_fare'], 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Driver earnings -->

    <div class="section-card">
        <h2>Driver Earnings Summary</h2>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Driver</th>
                        <th>Contact</th>
                        <th>Vehicle</th>
                        <th>Plate Number</th>
                        <th>Completed Trips</th>
                        <th>Total Accepted Fares</th>
                        <th>Average Fare</th>
                        <th>Last Completed Trip</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($driverReports)): ?>
                        <tr>
                            <td colspan="8" class="empty">
                                No driver earnings records found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($driverReports as $driver): ?>
                            <tr>
                                <td>
                                    <strong><?= e($driver['full_name']) ?></strong>
                                    <br>
                                    <small>Driver ID: <?= (int) $driver['driver_id'] ?></small>
                                </td>

                                <td><?= e($driver['phone']) ?></td>

                                <td><?= e($driver['vehicle_type'] ?? 'Not specified') ?></td>

                                <td><?= e($driver['plate_number'] ?? 'Not specified') ?></td>

                                <td>
                                    <?= number_format((int) $driver['completed_trips']) ?>
                                </td>

                                <td class="amount">
                                    ₱<?= number_format((float) $driver['total_fares'], 2) ?>
                                </td>

                                <td>
                                    ₱<?= number_format((float) $driver['average_fare'], 2) ?>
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

    <!-- Completed trip details -->

    <div class="section-card">
        <h2>Completed Trip Fare Details</h2>

        <p class="subtitle" style="margin-bottom: 15px;">
            Showing up to 200 completed trips, ordered from newest to oldest.
        </p>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Trip ID</th>
                        <th>Student</th>
                        <th>Driver</th>
                        <th>Pickup</th>
                        <th>Destination</th>
                        <th>Completed At</th>
                        <th>Accepted Fare</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($tripDetails)): ?>
                        <tr>
                            <td colspan="8" class="empty">
                                No completed trip records found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tripDetails as $trip): ?>
                            <tr>
                                <td>#<?= (int) $trip['booking_id'] ?></td>

                                <td>#<?= (int) $trip['trip_id'] ?></td>

                                <td><?= e($trip['student_name']) ?></td>

                                <td><?= e($trip['driver_name']) ?></td>

                                <td><?= e($trip['pickup_location']) ?></td>

                                <td><?= e($trip['destination']) ?></td>

                                <td>
                                    <?= e(date(
                                        'M d, Y h:i A',
                                        strtotime($trip['completed_at'])
                                    )) ?>
                                </td>

                                <td class="amount">
                                    ₱<?= number_format((float) $trip['accepted_fare'], 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <p class="footer-note">
            Fare amounts represent the accepted fare for each completed booking.
            Cancelled, expired, assigned, and ongoing bookings are excluded.
        </p>
    </div>

    <div class="footer-note" style="text-align: center; margin: 25px 0;">
        SRJ RIDE — Fare and Earnings Report
    </div>

</div>

</body>
</html>
