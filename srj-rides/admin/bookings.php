
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

date_default_timezone_set('Asia/Manila');

$pdo = $GLOBALS['pdo'];

/*
|--------------------------------------------------------------------------
| Safely Read GET Parameters
|--------------------------------------------------------------------------
*/

function bookingGetString(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

$search = bookingGetString('search');
$status = bookingGetString('status', 'ALL');

$fromDate = bookingGetString('from_date');
$toDate = bookingGetString('to_date');

$search = mb_substr($search, 0, 150);

$allowedStatuses = [
    'AWAITING_DRIVER',
    'DRIVER_ASSIGNED',
    'IN_PROGRESS',
    'COMPLETED',
    'CANCELLED',
    'EXPIRED'
];

if (
    $status !== 'ALL'
    && !in_array($status, $allowedStatuses, true)
) {
    $status = 'ALL';
}

/*
|--------------------------------------------------------------------------
| Date Validation
|--------------------------------------------------------------------------
*/

function isValidBookingDate(string $date): bool
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false
        && $parsed->format('Y-m-d') === $date;
}

$dateError = '';

if (!isValidBookingDate($fromDate)) {
    $dateError = 'The From Date is invalid.';
    $fromDate = '';
}

if (!isValidBookingDate($toDate)) {
    $dateError = 'The To Date is invalid.';
    $toDate = '';
}

if (
    $fromDate !== ''
    && $toDate !== ''
    && $fromDate > $toDate
) {
    $dateError = 'The From Date cannot be later than the To Date.';
    $fromDate = '';
    $toDate = '';
}

/*
|--------------------------------------------------------------------------
| Search Wildcard Escaping
|--------------------------------------------------------------------------
| Prevents user-entered % and _ from unintentionally acting
| as SQL LIKE wildcards.
*/

function escapeBookingLike(string $value): string
{
    return str_replace(
        ['!', '%', '_'],
        ['!!', '!%', '!_'],
        $value
    );
}

/*
|--------------------------------------------------------------------------
| Build Booking Filters
|--------------------------------------------------------------------------
*/

$where = [];
$params = [];

if ($status !== 'ALL') {
    $where[] = 'b.status = ?';
    $params[] = $status;
}

if ($search !== '') {

    $term = '%' . escapeBookingLike($search) . '%';

    if (ctype_digit($search)) {

        $where[] = "(
            b.id = ?
            OR s.full_name LIKE ? ESCAPE '!'
            OR s.email LIKE ? ESCAPE '!'
            OR s.phone LIKE ? ESCAPE '!'
            OR d.full_name LIKE ? ESCAPE '!'
            OR d.phone LIKE ? ESCAPE '!'
            OR b.pickup_location LIKE ? ESCAPE '!'
            OR b.destination LIKE ? ESCAPE '!'
        )";

        $params[] = (int) $search;

        for ($i = 0; $i < 7; $i++) {
            $params[] = $term;
        }

    } else {

        $where[] = "(
            s.full_name LIKE ? ESCAPE '!'
            OR s.email LIKE ? ESCAPE '!'
            OR s.phone LIKE ? ESCAPE '!'
            OR d.full_name LIKE ? ESCAPE '!'
            OR d.phone LIKE ? ESCAPE '!'
            OR b.pickup_location LIKE ? ESCAPE '!'
            OR b.destination LIKE ? ESCAPE '!'
        )";

        for ($i = 0; $i < 7; $i++) {
            $params[] = $term;
        }
    }
}

if ($fromDate !== '') {
    $where[] = 'b.created_at >= ?';
    $params[] = $fromDate . ' 00:00:00';
}

if ($toDate !== '') {
    $where[] = 'b.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $toDate;
}

/*
|--------------------------------------------------------------------------
| Retrieve Booking Records
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        b.id,
        b.student_id,
        b.driver_id,
        b.pickup_location,
        b.destination,
        b.pickup_time,
        b.estimated_fare,
        b.status,
        b.created_at,

        s.full_name AS student_name,
        s.email AS student_email,
        s.phone AS student_phone,

        d.full_name AS driver_name,
        d.phone AS driver_phone,

        t.trip_status

    FROM bookings b

    INNER JOIN users s
        ON s.id = b.student_id

    LEFT JOIN users d
        ON d.id = b.driver_id

    LEFT JOIN trips t
        ON t.booking_id = b.id
";

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY b.created_at DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$bookings = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Booking Statistics
|--------------------------------------------------------------------------
*/

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'AWAITING_DRIVER'), 0) AS awaiting,
        COALESCE(SUM(status = 'DRIVER_ASSIGNED'), 0) AS assigned,
        COALESCE(SUM(status = 'IN_PROGRESS'), 0) AS ongoing,
        COALESCE(SUM(status = 'COMPLETED'), 0) AS completed,
        COALESCE(SUM(status = 'CANCELLED'), 0) AS cancelled,
        COALESCE(SUM(status = 'EXPIRED'), 0) AS expired
    FROM bookings
");

$stats = $statsStmt->fetch();

/*
|--------------------------------------------------------------------------
| Display Helpers
|--------------------------------------------------------------------------
*/

function bookingStatusLabel($status): string
{
    if (empty($status)) {
        return 'Not Available';
    }

    return ucwords(
        strtolower(
            str_replace('_', ' ', (string) $status)
        )
    );
}

function bookingStatusColor($status): string
{
    return match ($status) {
        'AWAITING_DRIVER' => '#f59e0b',
        'DRIVER_ASSIGNED', 'ACCEPTED' => '#2563eb',
        'IN_PROGRESS', 'ON_TRIP' => '#0891b2',
        'COMPLETED', 'DONE' => '#16a34a',
        'CANCELLED' => '#dc2626',
        'EXPIRED' => '#64748b',
        'TO_PICKUP' => '#0d9488',
        'DRIVER_ARRIVED' => '#16a34a',
        default => '#64748b'
    };
}

function bookingFareLabel($driverId): string
{
    return !empty($driverId)
        ? 'Accepted Fare'
        : 'Proposed Fare';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Bookings | SRJ RIDE</title>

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
            font-family: Arial, sans-serif;
            color: #172b4d;
            margin: 0;
        }

        .page-container {
            max-width: 1600px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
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

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
            height: 100%;
            border-left: 4px solid #075374;
        }

        .stat-card.awaiting { border-left-color: #f59e0b; }
        .stat-card.assigned { border-left-color: #2563eb; }
        .stat-card.ongoing { border-left-color: #0891b2; }
        .stat-card.completed { border-left-color: #16a34a; }
        .stat-card.cancelled { border-left-color: #dc2626; }
        .stat-card.expired { border-left-color: #64748b; }

        .stat-card small {
            color: #64748b;
            font-size: 13px;
        }

        .stat-card h3 {
            font-size: 27px;
            font-weight: 700;
            margin: 8px 0 0;
        }

        .filter-card,
        .table-card {
            background: white;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .filter-heading {
            color: #073b63;
            font-weight: 700;
            margin-bottom: 18px;
        }

        .form-control,
        .form-select {
            min-height: 43px;
        }

        .table {
            vertical-align: middle;
            min-width: 1550px;
        }

        .table thead th {
            background: #f1f5f9;
            color: #475569;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
            padding: 13px;
        }

        .table td {
            font-size: 13px;
            padding: 13px;
        }

        .route-text {
            max-width: 220px;
            overflow-wrap: anywhere;
        }

        .student-name,
        .driver-name {
            font-weight: 700;
            color: #17324d;
        }

        .secondary-text {
            display: block;
            color: #64748b;
            font-size: 11px;
            margin-top: 4px;
            overflow-wrap: anywhere;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            color: white;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .booking-id {
            color: #075374;
            font-weight: 700;
        }

        .fare {
            font-weight: 700;
            color: #237a3b;
            white-space: nowrap;
        }

        .fare-label {
            display: block;
            color: #64748b;
            font-size: 10px;
            margin-bottom: 4px;
            white-space: nowrap;
        }

        .empty-state {
            padding: 40px 15px;
            text-align: center;
            color: #64748b;
        }

        .summary-text {
            color: #64748b;
            font-size: 13px;
        }

        .date-error {
            color: #b91c1c;
            font-size: 13px;
            margin-top: 12px;
        }

        .details-button {
            background: #075374;
            color: white;
            border: none;
            border-radius: 7px;
            padding: 8px 12px;
            text-decoration: none;
            display: inline-block;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .details-button:hover {
            background: #004b69;
            color: white;
        }

        @media (max-width: 600px) {

            .page-container {
                margin: 20px auto;
                padding: 0 12px;
            }

            .filter-card,
            .table-card {
                padding: 16px;
            }

            .page-header h2 {
                font-size: 23px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-card h3 {
                font-size: 23px;
            }

        }

    </style>

</head>

<body>

<div class="page-container">

    <div class="page-header">

        <div>
            <h2>Manage Bookings</h2>
            <p>View, search, and monitor all student ride bookings.</p>
        </div>

        <a href="dashboard.php" class="back-link">
            ← Admin Dashboard
        </a>

    </div>

    <!-- Booking Statistics -->

    <div class="row g-3 mb-4">

        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
            <div class="stat-card">
                <small>Total Bookings</small>
                <h3><?= (int) ($stats['total'] ?? 0) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
            <div class="stat-card awaiting">
                <small>Awaiting Driver</small>
                <h3><?= (int) ($stats['awaiting'] ?? 0) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
            <div class="stat-card assigned">
                <small>Driver Assigned</small>
                <h3><?= (int) ($stats['assigned'] ?? 0) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
            <div class="stat-card ongoing">
                <small>Ongoing</small>
                <h3><?= (int) ($stats['ongoing'] ?? 0) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
            <div class="stat-card completed">
                <small>Completed</small>
                <h3><?= (int) ($stats['completed'] ?? 0) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
            <div class="stat-card cancelled">
                <small>Cancelled</small>
                <h3><?= (int) ($stats['cancelled'] ?? 0) ?></h3>
            </div>
        </div>

        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
            <div class="stat-card expired">
                <small>Expired</small>
                <h3><?= (int) ($stats['expired'] ?? 0) ?></h3>
            </div>
        </div>

    </div>

    <!-- Search and Filters -->

    <div class="filter-card mb-4">

        <h5 class="filter-heading">
            Search and Filter Bookings
        </h5>

        <form method="GET" action="bookings.php">

            <div class="row g-3">

                <div class="col-md-6">

                    <label class="form-label" for="search">
                        Search
                    </label>

                    <input
                        type="text"
                        id="search"
                        name="search"
                        class="form-control"
                        placeholder="Booking ID, student, driver, phone or location..."
                        maxlength="150"
                        value="<?= e($search) ?>"
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label" for="status">
                        Booking Status
                    </label>

                    <select
                        name="status"
                        id="status"
                        class="form-select"
                    >

                        <option value="ALL" <?= $status === 'ALL' ? 'selected' : '' ?>>
                            All Statuses
                        </option>

                        <?php foreach ($allowedStatuses as $item): ?>

                            <option
                                value="<?= e($item) ?>"
                                <?= $status === $item ? 'selected' : '' ?>
                            >
                                <?= e(bookingStatusLabel($item)) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-6">

                    <label class="form-label" for="from_date">
                        From Booking Date
                    </label>

                    <input
                        type="date"
                        id="from_date"
                        name="from_date"
                        class="form-control"
                        value="<?= e($fromDate) ?>"
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label" for="to_date">
                        To Booking Date
                    </label>

                    <input
                        type="date"
                        id="to_date"
                        name="to_date"
                        class="form-control"
                        value="<?= e($toDate) ?>"
                    >

                </div>

                <div class="col-12 d-flex gap-2 flex-wrap">

                    <button type="submit" class="btn btn-primary">
                        Search Bookings
                    </button>

                    <a
                        href="bookings.php"
                        class="btn btn-outline-secondary"
                    >
                        Reset Filters
                    </a>

                </div>

            </div>

            <?php if ($dateError !== ''): ?>

                <div class="date-error">
                    <?= e($dateError) ?>
                </div>

            <?php endif; ?>

        </form>

    </div>

    <!-- Bookings Table -->

    <div class="table-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

            <h5 class="fw-bold mb-0">
                All Ride Bookings
            </h5>

            <span class="summary-text">
                Showing <?= count($bookings) ?> booking(s), maximum 200
            </span>

        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>

                    <tr>
                        <th>Booking ID</th>
                        <th>Student</th>
                        <th>Pickup Location</th>
                        <th>Destination</th>
                        <th>Assigned Driver</th>
                        <th>Pickup Schedule</th>
                        <th>Fare</th>
                        <th>Booking Status</th>
                        <th>Trip Status</th>
                        <th>Booking Date</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($bookings)): ?>

                    <tr>
                        <td colspan="11">

                            <div class="empty-state">
                                <h6>No bookings found.</h6>
                                <p class="mb-0">
                                    Try changing your search or filters.
                                </p>
                            </div>

                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($bookings as $booking): ?>

                        <tr>

                            <td>
                                <span class="booking-id">
                                    #<?= (int) $booking['id'] ?>
                                </span>
                            </td>

                            <td>

                                <span class="student-name">
                                    <?= e($booking['student_name']) ?>
                                </span>

                                <span class="secondary-text">
                                    <?= e($booking['student_phone'] ?? 'No phone') ?>
                                </span>

                                <span class="secondary-text">
                                    <?= e($booking['student_email'] ?? '') ?>
                                </span>

                            </td>

                            <td>
                                <div class="route-text">
                                    <?= e($booking['pickup_location']) ?>
                                </div>
                            </td>

                            <td>
                                <div class="route-text">
                                    <?= e($booking['destination']) ?>
                                </div>
                            </td>

                            <td>

                                <?php if (!empty($booking['driver_name'])): ?>

                                    <span class="driver-name">
                                        <?= e($booking['driver_name']) ?>
                                    </span>

                                    <span class="secondary-text">
                                        <?= e($booking['driver_phone'] ?? 'No phone') ?>
                                    </span>

                                <?php else: ?>

                                    <span class="text-muted">
                                        Not assigned
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <?= !empty($booking['pickup_time'])
                                    ? e(date(
                                        'M d, Y h:i A',
                                        strtotime($booking['pickup_time'])
                                    ))
                                    : 'Not specified' ?>

                            </td>

                            <td>

                                <span class="fare-label">
                                    <?= e(bookingFareLabel($booking['driver_id'])) ?>
                                </span>

                                <span class="fare">
                                    ₱<?= number_format(
                                        (float) $booking['estimated_fare'],
                                        2
                                    ) ?>
                                </span>

                            </td>

                            <td>

                                <span
                                    class="status-badge"
                                    style="background: <?= e(
                                        bookingStatusColor($booking['status'])
                                    ) ?>"
                                >
                                    <?= e(bookingStatusLabel($booking['status'])) ?>
                                </span>

                            </td>

                            <td>

                                <?php if (!empty($booking['trip_status'])): ?>

                                    <span
                                        class="status-badge"
                                        style="background: <?= e(
                                            bookingStatusColor($booking['trip_status'])
                                        ) ?>"
                                    >
                                        <?= e(bookingStatusLabel($booking['trip_status'])) ?>
                                    </span>

                                <?php else: ?>

                                    <span class="text-muted">
                                        No trip yet
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <?= !empty($booking['created_at'])
                                    ? e(date(
                                        'M d, Y h:i A',
                                        strtotime($booking['created_at'])
                                    ))
                                    : 'Date unavailable' ?>

                            </td>

                            <td>

                                <a
                                    href="booking-details.php?id=<?= (int) $booking['id'] ?>"
                                    class="details-button"
                                >
                                    View Details
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>
