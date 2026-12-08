
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

date_default_timezone_set('Asia/Manila');

$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

function validReportDate($date): bool
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

if (!validReportDate($fromDate)) {
    $fromDate = '';
}

if (!validReportDate($toDate)) {
    $toDate = '';
}

$dateError = '';

if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    $dateError = 'The From Date cannot be later than the To Date.';
    $fromDate = '';
    $toDate = '';
}

// Build date conditions for the selected reporting period.
$where = [];
$params = [];

if ($fromDate !== '') {
    $where[] = 'b.created_at >= ?';
    $params[] = $fromDate . ' 00:00:00';
}

if ($toDate !== '') {
    $where[] = 'b.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $toDate . ' 00:00:00';
}

$dateCondition = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

// Overall report statistics for selected date range.
$statsSql = "
    SELECT
        COUNT(*) AS total_bookings,

        COALESCE(SUM(b.status = 'AWAITING_DRIVER'), 0) AS awaiting,
        COALESCE(SUM(b.status = 'DRIVER_ASSIGNED'), 0) AS assigned,
        COALESCE(SUM(b.status = 'IN_PROGRESS'), 0) AS ongoing,
        COALESCE(SUM(b.status = 'COMPLETED'), 0) AS completed,
        COALESCE(SUM(b.status = 'CANCELLED'), 0) AS cancelled,
        COALESCE(SUM(b.status = 'EXPIRED'), 0) AS expired,

        COALESCE(
            SUM(
                CASE
                    WHEN b.status = 'COMPLETED'
                    THEN b.estimated_fare
                    ELSE 0
                END
            ),
            0
        ) AS total_completed_fares

    FROM bookings b

    $dateCondition
";

$statsStmt = $pdo->prepare($statsSql);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$totalBookings = (int) $stats['total_bookings'];
$completed = (int) $stats['completed'];
$cancelled = (int) $stats['cancelled'];
$expired = (int) $stats['expired'];

$totalFares = (float) $stats['total_completed_fares'];

$completionRate = $totalBookings > 0
    ? ($completed / $totalBookings) * 100
    : 0;

$cancellationRate = $totalBookings > 0
    ? ($cancelled / $totalBookings) * 100
    : 0;

// Monthly booking and accepted fare summary for the current year.
$currentYear = (int) date('Y');

$monthlyStmt = $pdo->prepare("
    SELECT
        MONTH(b.created_at) AS month_number,
        DATE_FORMAT(b.created_at, '%M') AS month_name,

        COUNT(*) AS total_bookings,

        COALESCE(
            SUM(b.status = 'COMPLETED'),
            0
        ) AS completed,

        COALESCE(
            SUM(b.status = 'CANCELLED'),
            0
        ) AS cancelled,

        COALESCE(
            SUM(
                CASE
                    WHEN b.status = 'COMPLETED'
                    THEN b.estimated_fare
                    ELSE 0
                END
            ),
            0
        ) AS completed_fares

    FROM bookings b

    WHERE YEAR(b.created_at) = ?

    GROUP BY
        MONTH(b.created_at),
        DATE_FORMAT(b.created_at, '%M')

    ORDER BY MONTH(b.created_at)
");

$monthlyStmt->execute([$currentYear]);
$monthlyReports = $monthlyStmt->fetchAll();

// Highest booking month.
$highestMonth = null;
$highestBookings = 0;

foreach ($monthlyReports as $month) {
    if ((int) $month['total_bookings'] > $highestBookings) {
        $highestBookings = (int) $month['total_bookings'];
        $highestMonth = $month['month_name'];
    }
}

function reportPeso($amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function reportStatusColor($status): string
{
    return match ($status) {
        'AWAITING_DRIVER' => '#f59e0b',
        'DRIVER_ASSIGNED' => '#2563eb',
        'IN_PROGRESS' => '#0891b2',
        'COMPLETED' => '#16a34a',
        'CANCELLED' => '#dc2626',
        'EXPIRED' => '#64748b',
        default => '#64748b'
    };
}

$reportPeriod = 'All Booking Dates';

if ($fromDate !== '' && $toDate !== '') {
    $reportPeriod = date('M d, Y', strtotime($fromDate))
        . ' – ' . date('M d, Y', strtotime($toDate));
} elseif ($fromDate !== '') {
    $reportPeriod = 'From ' . date('M d, Y', strtotime($fromDate));
} elseif ($toDate !== '') {
    $reportPeriod = 'Until ' . date('M d, Y', strtotime($toDate));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reports and Analytics | SRJ RIDE</title>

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
            margin: 0;
        }

        .page-container {
            max-width: 1500px;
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
            margin-bottom: 5px;
        }

        .page-header p {
            color: #64748b;
            margin: 0;
        }

        .back-link {
            background: #075374;
            color: white;
            padding: 10px 17px;
            border-radius: 8px;
            text-decoration: none;
        }

        .back-link:hover {
            background: #004b69;
            color: white;
        }

        .filter-card,
        .report-card {
            background: white;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .section-title {
            color: #073b63;
            font-weight: 700;
            margin-bottom: 18px;
        }

        .form-control {
            min-height: 43px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            height: 100%;
            border-left: 4px solid #075374;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .stat-card small {
            color: #64748b;
            font-size: 13px;
        }

        .stat-card h3 {
            font-size: 25px;
            font-weight: 700;
            margin: 9px 0 0;
        }

        .stat-card.total {
            border-left-color: #075374;
        }

        .stat-card.completed {
            border-left-color: #16a34a;
        }

        .stat-card.cancelled {
            border-left-color: #dc2626;
        }

        .stat-card.revenue {
            border-left-color: #f5b82e;
        }

        .stat-card.assigned {
            border-left-color: #2563eb;
        }

        .stat-card.ongoing {
            border-left-color: #0891b2;
        }

        .stat-card.awaiting {
            border-left-color: #f59e0b;
        }

        .stat-card.expired {
            border-left-color: #64748b;
        }

        .report-table {
            min-width: 700px;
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

        .fare {
            font-weight: 700;
            color: #237a3b;
            white-space: nowrap;
        }

        .progress {
            height: 9px;
            background: #e2e8f0;
            border-radius: 20px;
        }

        .progress-bar {
            border-radius: 20px;
        }

        .period-label {
            color: #64748b;
            font-size: 13px;
        }

        .empty-state {
            text-align: center;
            color: #64748b;
            padding: 35px 15px;
        }

        .report-note {
            background: #eff6ff;
            color: #1e40af;
            padding: 13px 15px;
            border-radius: 8px;
            font-size: 13px;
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

            .report-card,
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

        }

        @media (max-width: 600px) {

            .page-container {
                margin: 20px auto;
                padding: 0 12px;
            }

            .filter-card,
            .report-card {
                padding: 16px;
            }

            .page-header h2 {
                font-size: 23px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-card h3 {
                font-size: 22px;
            }

        }

    </style>

</head>

<body>

<div class="page-container">

    <div class="page-header no-print">

        <div>
            <h2>Reports and Analytics</h2>
            <p>Monitor SRJ RIDE bookings, completed trips, and accepted fares.</p>
        </div>

        <a href="dashboard.php" class="back-link">
            ← Admin Dashboard
        </a>

    </div>

    <div class="print-header">
        <h2>SRJ RIDE</h2>
        <h3>Booking and Fare Report</h3>
        <p><?= e($reportPeriod) ?></p>
        <p>Generated: <?= date('F d, Y h:i A') ?></p>
    </div>

    <!-- Date Filter -->
    <div class="filter-card mb-4 no-print">

        <h5 class="section-title">
            Report Date Range
        </h5>

        <form method="GET" action="reports.php">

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

                <div class="col-12 d-flex gap-2 flex-wrap">

                    <a
                        href="reports.php"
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

    <!-- Reporting Period -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

        <h5 class="fw-bold mb-0">
            Report Overview
        </h5>

        <span class="period-label">
            Period: <?= e($reportPeriod) ?>
        </span>

    </div>

    <!-- Main Statistics -->
    <div class="row g-3 mb-4">

        <div class="col-6 col-md-4 col-lg-3">
            <div class="stat-card total">
                <small>Total Bookings</small>
                <h3><?= number_format($totalBookings) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <div class="stat-card completed">
                <small>Completed Trips</small>
                <h3><?= number_format($completed) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <div class="stat-card cancelled">
                <small>Cancelled Bookings</small>
                <h3><?= number_format($cancelled) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <div class="stat-card revenue">
                <small>Total Completed Fares</small>
                <h3><?= e(reportPeso($totalFares)) ?></h3>
            </div>
        </div>

    </div>

    <!-- Booking Status Statistics -->
    <div class="report-card mb-4">

        <h5 class="section-title">
            Booking Status Summary
        </h5>

        <div class="row g-3">

            <div class="col-6 col-md-3">
                <div class="stat-card awaiting">
                    <small>Awaiting Driver</small>
                    <h3><?= number_format((int) $stats['awaiting']) ?></h3>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div class="stat-card assigned">
                    <small>Driver Assigned</small>
                    <h3><?= number_format((int) $stats['assigned']) ?></h3>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div class="stat-card ongoing">
                    <small>Ongoing</small>
                    <h3><?= number_format((int) $stats['ongoing']) ?></h3>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div class="stat-card expired">
                    <small>Expired</small>
                    <h3><?= number_format($expired) ?></h3>
                </div>
            </div>

        </div>

    </div>

    <!-- Performance Indicators -->
    <div class="report-card mb-4">

        <h5 class="section-title">
            Booking Performance
        </h5>

        <div class="row g-4">

            <div class="col-md-6">

                <div class="d-flex justify-content-between mb-2">

                    <strong>Completion Rate</strong>

                    <strong>
                        <?= number_format($completionRate, 1) ?>%
                    </strong>

                </div>

                <div class="progress">
                    <div
                        class="progress-bar bg-success"
                        style="width: <?= min(100, $completionRate) ?>%"
                    ></div>
                </div>

            </div>

            <div class="col-md-6">

                <div class="d-flex justify-content-between mb-2">

                    <strong>Cancellation Rate</strong>

                    <strong>
                        <?= number_format($cancellationRate, 1) ?>%
                    </strong>

                </div>

                <div class="progress">
                    <div
                        class="progress-bar bg-danger"
                        style="width: <?= min(100, $cancellationRate) ?>%"
                    ></div>
                </div>

            </div>

        </div>

    </div>

    <!-- Monthly Summary -->
    <div class="report-card mb-4">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

            <div>
                <h5 class="section-title mb-1">
                    Monthly Booking and Fare Summary
                </h5>

                <span class="period-label">
                    Calendar year <?= $currentYear ?>
                </span>
            </div>

        </div>

        <div class="report-note mb-3">
            Monthly figures are based on booking creation dates.
            Completed fares include only bookings marked COMPLETED.
            These monthly figures cover the current calendar year,
            independently of the date filter above.
        </div>

        <div class="table-responsive">

            <table class="table table-hover report-table">

                <thead>

                    <tr>
                        <th>Month</th>
                        <th>Total Bookings</th>
                        <th>Completed</th>
                        <th>Cancelled</th>
                        <th>Completed Fares</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($monthlyReports)): ?>

                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                No monthly booking records found for <?= $currentYear ?>.
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($monthlyReports as $month): ?>

                        <tr>

                            <td class="fw-bold">
                                <?= e($month['month_name']) ?>
                            </td>

                            <td>
                                <?= number_format((int) $month['total_bookings']) ?>
                            </td>

                            <td class="text-success fw-bold">
                                <?= number_format((int) $month['completed']) ?>
                            </td>

                            <td class="text-danger fw-bold">
                                <?= number_format((int) $month['cancelled']) ?>
                            </td>

                            <td class="fare">
                                <?= e(reportPeso($month['completed_fares'])) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <?php if ($highestMonth !== null): ?>

            <div class="report-note mt-3">
                Highest booking activity: <strong><?= e($highestMonth) ?></strong>
                with <?= number_format($highestBookings) ?> booking(s).
            </div>

        <?php endif; ?>

    </div>

    <!-- Report Explanation -->
    <div class="report-card mb-4">

        <h5 class="section-title">
            Report Information
        </h5>

        <ul class="mb-0">

            <li class="mb-2">
                <strong>Total Bookings:</strong>
                All bookings within the selected date range.
            </li>

            <li class="mb-2">
                <strong>Completed Trips:</strong>
                Bookings with status COMPLETED.
            </li>

            <li class="mb-2">
                <strong>Total Completed Fares:</strong>
                Sum of the accepted student fares for completed bookings only.
            </li>

            <li class="mb-2">
                <strong>Completion Rate:</strong>
                Completed bookings divided by total bookings.
            </li>

            <li>
                <strong>Cancellation Rate:</strong>
                Cancelled bookings divided by total bookings.
            </li>

        </ul>

    </div>

</div>

</body>
</html>
