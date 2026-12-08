
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

date_default_timezone_set('Asia/Manila');

$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

function validAnalyticsDate($date): bool
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

if (!validAnalyticsDate($fromDate)) {
    $fromDate = '';
}

if (!validAnalyticsDate($toDate)) {
    $toDate = '';
}

$dateError = '';

if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    $dateError = 'From Date cannot be later than To Date.';
    $fromDate = '';
    $toDate = '';
}

$where = [];
$params = [];

if ($fromDate !== '') {
    $where[] = 'created_at >= ?';
    $params[] = $fromDate . ' 00:00:00';
}

if ($toDate !== '') {
    $where[] = 'created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $toDate . ' 00:00:00';
}

$whereSql = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

$statusNames = [
    'AWAITING_DRIVER' => 'Awaiting Driver',
    'DRIVER_ASSIGNED' => 'Driver Assigned',
    'IN_PROGRESS' => 'In Progress',
    'COMPLETED' => 'Completed',
    'CANCELLED' => 'Cancelled',
    'EXPIRED' => 'Expired'
];

$statusColors = [
    'AWAITING_DRIVER' => '#f59e0b',
    'DRIVER_ASSIGNED' => '#2563eb',
    'IN_PROGRESS' => '#0891b2',
    'COMPLETED' => '#16a34a',
    'CANCELLED' => '#dc2626',
    'EXPIRED' => '#64748b'
];

// Overall booking statistics.
$summaryStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'AWAITING_DRIVER'), 0) AS awaiting,
        COALESCE(SUM(status = 'DRIVER_ASSIGNED'), 0) AS assigned,
        COALESCE(SUM(status = 'IN_PROGRESS'), 0) AS ongoing,
        COALESCE(SUM(status = 'COMPLETED'), 0) AS completed,
        COALESCE(SUM(status = 'CANCELLED'), 0) AS cancelled,
        COALESCE(SUM(status = 'EXPIRED'), 0) AS expired
    FROM bookings
    $whereSql
");

$summaryStmt->execute($params);
$summary = $summaryStmt->fetch();

$total = (int) $summary['total'];

$completed = (int) $summary['completed'];
$cancelled = (int) $summary['cancelled'];
$assigned = (int) $summary['assigned'];
$ongoing = (int) $summary['ongoing'];
$awaiting = (int) $summary['awaiting'];
$expired = (int) $summary['expired'];

$completionRate = $total > 0
    ? ($completed / $total) * 100
    : 0;

$cancellationRate = $total > 0
    ? ($cancelled / $total) * 100
    : 0;

// Average completed fare.
$fareStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(estimated_fare), 0) AS total_fares,
        COALESCE(AVG(estimated_fare), 0) AS average_fare
    FROM bookings
    $whereSql
    " . ($whereSql !== '' ? " AND " : " WHERE ") . "
    status = 'COMPLETED'
");

$fareStmt->execute($params);
$fareStats = $fareStmt->fetch();

$totalFares = (float) $fareStats['total_fares'];
$averageFare = (float) $fareStats['average_fare'];

// Bookings by day of the week.
$weekdayStmt = $pdo->prepare("
    SELECT
        DAYOFWEEK(created_at) AS weekday_number,
        DAYNAME(created_at) AS weekday_name,
        COUNT(*) AS total_bookings
    FROM bookings
    $whereSql
    GROUP BY DAYOFWEEK(created_at), DAYNAME(created_at)
    ORDER BY DAYOFWEEK(created_at)
");

$weekdayStmt->execute($params);
$weekdayRows = $weekdayStmt->fetchAll();

$weekdayData = [];

foreach ($weekdayRows as $row) {
    $weekdayData[(int) $row['weekday_number']] = [
        'name' => $row['weekday_name'],
        'count' => (int) $row['total_bookings']
    ];
}

$weekdays = [
    2 => 'Monday',
    3 => 'Tuesday',
    4 => 'Wednesday',
    5 => 'Thursday',
    6 => 'Friday',
    7 => 'Saturday',
    1 => 'Sunday'
];

$maxWeekdayBookings = 0;

foreach ($weekdayData as $day) {
    $maxWeekdayBookings = max($maxWeekdayBookings, $day['count']);
}

$highestWeekday = null;
$highestWeekdayCount = 0;

foreach ($weekdayData as $day) {
    if ($day['count'] > $highestWeekdayCount) {
        $highestWeekdayCount = $day['count'];
        $highestWeekday = $day['name'];
    }
}

function analyticsPeso($amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

$period = 'All Booking Dates';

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

    <title>Booking Statistics | SRJ RIDE</title>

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

        .container-page {
            max-width: 1400px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .header h2 {
            font-weight: 700;
        }

        .header p {
            color: #64748b;
            margin: 0;
        }

        .nav-link-button {
            display: inline-block;
            background: #075374;
            color: white;
            text-decoration: none;
            padding: 10px 16px;
            border-radius: 8px;
        }

        .nav-link-button:hover {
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
            margin-bottom: 20px;
        }

        .stat-card {
            height: 100%;
            border-left: 4px solid #075374;
        }

        .stat-card small {
            color: #64748b;
        }

        .stat-card h3 {
            font-size: 25px;
            font-weight: 700;
            margin-top: 8px;
            margin-bottom: 0;
        }

        .status-row {
            margin-bottom: 20px;
        }

        .status-heading {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            font-size: 14px;
            margin-bottom: 7px;
        }

        .progress {
            height: 12px;
            border-radius: 20px;
            background: #e2e8f0;
        }

        .progress-bar {
            border-radius: 20px;
        }

        .weekday-row {
            display: grid;
            grid-template-columns: 100px 1fr 45px;
            align-items: center;
            gap: 12px;
            margin-bottom: 17px;
            font-size: 13px;
        }

        .weekday-track {
            height: 13px;
            background: #e2e8f0;
            border-radius: 20px;
            overflow: hidden;
        }

        .weekday-fill {
            height: 100%;
            background: #075374;
            border-radius: 20px;
            min-width: 0;
        }

        .filter-input {
            min-height: 43px;
        }

        .period {
            color: #64748b;
            font-size: 13px;
        }

        .print-header {
            display: none;
        }

        @media print {

            body {
                background: white;
            }

            .container-page {
                margin: 0;
                max-width: 100%;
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
        }

        @media (max-width: 600px) {

            .container-page {
                margin: 20px auto;
                padding: 0 12px;
            }

            .panel,
            .stat-card {
                padding: 16px;
            }

            .weekday-row {
                grid-template-columns: 75px 1fr 30px;
                gap: 8px;
            }
        }

    </style>

</head>

<body>

<div class="container-page">

    <div class="header no-print">

        <div>
            <h2>Booking Statistics</h2>
            <p>Analyze booking statuses and ride activity.</p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="reports.php" class="nav-link-button">
                ← Reports Dashboard
            </a>

            <a href="dashboard.php" class="nav-link-button">
                Admin Home
            </a>

        </div>

    </div>

    <div class="print-header">
        <h2>SRJ RIDE</h2>
        <h3>Booking Statistics and Analytics</h3>
        <p><?= e($period) ?></p>
        <p>Generated: <?= date('F d, Y h:i A') ?></p>
    </div>

    <div class="panel mb-4 no-print">

        <h5 class="panel-title">Filter Booking Period</h5>

        <form method="GET" action="booking-statistics.php">

            <div class="row g-3">

                <div class="col-md-5">
                    <label class="form-label">From Date</label>
                    <input
                        type="date"
                        name="from_date"
                        class="form-control filter-input"
                        value="<?= e($fromDate) ?>"
                    >
                </div>

                <div class="col-md-5">
                    <label class="form-label">To Date</label>
                    <input
                        type="date"
                        name="to_date"
                        class="form-control filter-input"
                        value="<?= e($toDate) ?>"
                    >
                </div>

                <div class="col-md-2 d-flex align-items-end">
                    <button class="btn btn-primary w-100" type="submit">
                        Apply
                    </button>
                </div>

                <div class="col-12 d-flex gap-2">

                    <a
                        href="booking-statistics.php"
                        class="btn btn-outline-secondary"
                    >
                        Reset
                    </a>

                    <button
                        type="button"
                        class="btn btn-success"
                        onclick="window.print()"
                    >
                        Print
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
        <h5 class="fw-bold mb-0">Overview</h5>
        <span class="period">Period: <?= e($period) ?></span>
    </div>

    <div class="row g-3 mb-4">

        <div class="col-6 col-md-4">
            <div class="stat-card">
                <small>Total Bookings</small>
                <h3><?= number_format($total) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#16a34a;">
                <small>Completed</small>
                <h3><?= number_format($completed) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#dc2626;">
                <small>Cancelled</small>
                <h3><?= number_format($cancelled) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#f59e0b;">
                <small>Awaiting Driver</small>
                <h3><?= number_format($awaiting) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#2563eb;">
                <small>Driver Assigned</small>
                <h3><?= number_format($assigned) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="stat-card" style="border-left-color:#0891b2;">
                <small>In Progress</small>
                <h3><?= number_format($ongoing) ?></h3>
            </div>
        </div>

    </div>

    <div class="row g-3 mb-4">

        <div class="col-md-6">

            <div class="stat-card" style="border-left-color:#16a34a;">

                <small>Total Completed Fares</small>

                <h3>
                    <?= e(analyticsPeso($totalFares)) ?>
                </h3>

                <small>Accepted fares from completed bookings</small>

            </div>

        </div>

        <div class="col-md-6">

            <div class="stat-card" style="border-left-color:#f5b82e;">

                <small>Average Completed Fare</small>

                <h3>
                    <?= e(analyticsPeso($averageFare)) ?>
                </h3>

                <small>Average accepted fare per completed booking</small>

            </div>

        </div>

    </div>

    <div class="panel mb-4">

        <h5 class="panel-title">Booking Status Distribution</h5>

        <?php foreach ($statusNames as $status => $label): ?>

            <?php

            $count = (int) $summary[
                strtolower(
                    str_replace(
                        ['AWAITING_DRIVER', 'DRIVER_ASSIGNED', 'IN_PROGRESS'],
                        ['awaiting', 'assigned', 'ongoing'],
                        $status
                    )
                )
            ];

            $percentage = $total > 0
                ? ($count / $total) * 100
                : 0;

            ?>

            <div class="status-row">

                <div class="status-heading">

                    <strong><?= e($label) ?></strong>

                    <span>
                        <?= number_format($count) ?>
                        (<?= number_format($percentage, 1) ?>%)
                    </span>

                </div>

                <div class="progress">

                    <div
                        class="progress-bar"
                        style="
                            width: <?= min(100, $percentage) ?>%;
                            background: <?= e($statusColors[$status]) ?>;
                        "
                    ></div>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

    <div class="panel mb-4">

        <h5 class="panel-title">Booking Activity by Day of the Week</h5>

        <?php foreach ($weekdays as $number => $dayName): ?>

            <?php

            $dayCount = $weekdayData[$number]['count'] ?? 0;

            $dayPercentage = $maxWeekdayBookings > 0
                ? ($dayCount / $maxWeekdayBookings) * 100
                : 0;

            ?>

            <div class="weekday-row">

                <strong><?= e($dayName) ?></strong>

                <div class="weekday-track">

                    <div
                        class="weekday-fill"
                        style="width: <?= $dayPercentage ?>%;"
                    ></div>

                </div>

                <span class="text-end fw-bold">
                    <?= number_format($dayCount) ?>
                </span>

            </div>

        <?php endforeach; ?>

        <?php if ($total === 0): ?>

            <p class="text-center text-muted mb-0">
                No booking records found for this period.
            </p>

        <?php endif; ?>

        <?php if ($highestWeekday !== null): ?>

            <div class="alert alert-primary mt-4 mb-0">
                Highest booking activity:
                <strong><?= e($highestWeekday) ?></strong>,
                with <?= number_format($highestWeekdayCount) ?> booking(s).
            </div>

        <?php endif; ?>

    </div>

    <div class="panel">

        <h5 class="panel-title">Analytics Notes</h5>

        <ul class="mb-0">

            <li class="mb-2">
                Booking statistics use the booking creation date.
            </li>

            <li class="mb-2">
                Completion rate is calculated from completed bookings
                divided by all bookings in the selected period.
            </li>

            <li class="mb-2">
                Cancellation rate is calculated from cancelled bookings
                divided by all bookings in the selected period.
            </li>

            <li>
                Fare statistics use the accepted student-proposed fare
                from completed bookings only.
            </li>

        </ul>

    </div>

</div>

</body>
</html>
