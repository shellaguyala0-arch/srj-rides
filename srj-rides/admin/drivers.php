
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? 'ALL';

$allowedFilters = ['ALL', 'PENDING', 'APPROVED', 'REJECTED'];

if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'ALL';
}

$sql = "
    SELECT
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.status AS account_status,
        u.created_at,
        dp.plate_number,
        dp.vehicle_type,
        dp.is_available,
        dp.approval_status
    FROM users u
    INNER JOIN driver_profiles dp ON dp.user_id = u.id
    WHERE u.role = 'DRIVER'
";

$params = [];

if ($statusFilter !== 'ALL') {
    $sql .= " AND dp.approval_status = ?";
    $params[] = $statusFilter;
}

if ($search !== '') {
    $sql .= "
        AND (
            u.full_name LIKE ?
            OR u.email LIKE ?
            OR u.phone LIKE ?
            OR dp.plate_number LIKE ?
        )
    ";

    $searchTerm = '%' . $search . '%';

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$sql .= " ORDER BY
    CASE dp.approval_status
        WHEN 'PENDING' THEN 1
        WHEN 'APPROVED' THEN 2
        WHEN 'REJECTED' THEN 3
        ELSE 4
    END,
    u.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$drivers = $stmt->fetchAll();

$countStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(approval_status = 'PENDING') AS pending,
        SUM(approval_status = 'APPROVED') AS approved,
        SUM(approval_status = 'REJECTED') AS rejected
    FROM driver_profiles
");

$counts = $countStmt->fetch();

function driver_status_label(string $status): string
{
    return match ($status) {
        'PENDING' => 'Pending Review',
        'APPROVED' => 'Approved',
        'REJECTED' => 'Rejected',
        default => $status
    };
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Drivers | SRJ RIDE Admin</title>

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
            padding: 20px 25px;
        }

        .container {
            max-width: 1150px;
            margin: 30px auto;
            padding: 20px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }

        .summary-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .summary-card h3 {
            margin: 0 0 8px;
            color: #64748b;
            font-size: 14px;
        }

        .summary-card strong {
            font-size: 27px;
            color: #075374;
        }

        .filter-box {
            background: white;
            padding: 18px;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        .filter-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .filter-form input,
        .filter-form select {
            padding: 11px;
            border: 1px solid #d5dee8;
            border-radius: 7px;
            font-size: 14px;
        }

        .filter-form input {
            flex: 1;
            min-width: 190px;
        }

        .button {
            display: inline-block;
            padding: 10px 15px;
            border: none;
            border-radius: 7px;
            background: #075374;
            color: white;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
        }

        .driver-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 15px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .driver-card h3 {
            margin-top: 0;
            color: #073b63;
        }

        .driver-details {
            color: #64748b;
            line-height: 1.9;
        }

        .badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .pending {
            background: #fff1cc;
            color: #805900;
        }

        .approved {
            background: #e8f7ed;
            color: #237a3b;
        }

        .rejected {
            background: #fde8e8;
            color: #a52a2a;
        }

        .actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 15px;
        }

        .approve-button {
            background: #237a3b;
        }

        .reject-button {
            background: #b42318;
        }

        .empty {
            background: white;
            padding: 30px;
            border-radius: 12px;
            text-align: center;
        }

        .notice {
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 18px;
            background: #e8f7ed;
            color: #237a3b;
        }

        @media (max-width: 600px) {
            .container {
                padding: 12px;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>SRJ RIDE</h2>
    <p>Admin Dashboard / Manage Drivers</p>
</header>

<main class="container">

    <h1>Manage Drivers</h1>
    <p>Review driver registrations and manage driver approvals.</p>

    <?php if (isset($_GET['updated'])): ?>
        <div class="notice">
            Driver account updated successfully.
        </div>
    <?php endif; ?>

    <section class="summary-grid">

        <div class="summary-card">
            <h3>Total Drivers</h3>
            <strong><?= (int) ($counts['total'] ?? 0) ?></strong>
        </div>

        <div class="summary-card">
            <h3>Pending Applications</h3>
            <strong><?= (int) ($counts['pending'] ?? 0) ?></strong>
        </div>

        <div class="summary-card">
            <h3>Approved Drivers</h3>
            <strong><?= (int) ($counts['approved'] ?? 0) ?></strong>
        </div>

        <div class="summary-card">
            <h3>Rejected Applications</h3>
            <strong><?= (int) ($counts['rejected'] ?? 0) ?></strong>
        </div>

    </section>

    <section class="filter-box">

        <form method="GET" class="filter-form">

            <input
                type="search"
                name="search"
                placeholder="Search name, email, phone, or plate number"
                value="<?= e($search) ?>"
            >

            <select name="status">
                <option value="ALL" <?= $statusFilter === 'ALL' ? 'selected' : '' ?>>
                    All Drivers
                </option>

                <option value="PENDING" <?= $statusFilter === 'PENDING' ? 'selected' : '' ?>>
                    Pending
                </option>

                <option value="APPROVED" <?= $statusFilter === 'APPROVED' ? 'selected' : '' ?>>
                    Approved
                </option>

                <option value="REJECTED" <?= $statusFilter === 'REJECTED' ? 'selected' : '' ?>>
                    Rejected
                </option>
            </select>

            <button type="submit" class="button">
                Search
            </button>

            <a href="drivers.php" class="button">
                Reset
            </a>

        </form>

    </section>

    <?php if (empty($drivers)): ?>

        <div class="empty">
            <h3>No drivers found</h3>
            <p>There are no driver records matching your search.</p>
        </div>

    <?php else: ?>

        <?php foreach ($drivers as $driver): ?>

            <?php
                $statusClass = strtolower($driver['approval_status']);
            ?>

            <section class="driver-card">

                <h3><?= e($driver['full_name']) ?></h3>

                <span class="badge <?= e($statusClass) ?>">
                    <?= e(driver_status_label($driver['approval_status'])) ?>
                </span>

                <div class="driver-details">

                    <div>
                        <strong>Email:</strong>
                        <?= e($driver['email']) ?>
                    </div>

                    <div>
                        <strong>Phone:</strong>
                        <?= e($driver['phone']) ?>
                    </div>

                    <div>
                        <strong>Plate Number:</strong>
                        <?= e($driver['plate_number']) ?>
                    </div>

                    <div>
                        <strong>Vehicle:</strong>
                        <?= e($driver['vehicle_type']) ?>
                    </div>

                    <div>
                        <strong>Availability:</strong>
                        <?= (int) $driver['is_available'] === 1
                            ? 'Available'
                            : 'Not Available' ?>
                    </div>

                    <div>
                        <strong>Registered:</strong>
                        <?= e(date('M d, Y h:i A', strtotime($driver['created_at']))) ?>
                    </div>

                    <div>
                        <strong>Account Status:</strong>
                        <?= e($driver['account_status']) ?>
                    </div>

                </div>

                <?php if ($driver['approval_status'] !== 'APPROVED'): ?>

                    <div class="actions">

                        <form
                            method="POST"
                            action="update-driver-status.php"
                            onsubmit="return confirm('Approve this driver account?');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="driver_id"
                                value="<?= (int) $driver['id'] ?>"
                            >

                            <input
                                type="hidden"
                                name="decision"
                                value="APPROVED"
                            >

                            <button
                                type="submit"
                                class="button approve-button"
                            >
                                Approve Driver
                            </button>

                        </form>

                        <form
                            method="POST"
                            action="update-driver-status.php"
                            onsubmit="return confirm('Reject this driver application?');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="driver_id"
                                value="<?= (int) $driver['id'] ?>"
                            >

                            <input
                                type="hidden"
                                name="decision"
                                value="REJECTED"
                            >

                            <button
                                type="submit"
                                class="button reject-button"
                            >
                                Reject Driver
                            </button>

                        </form>

                    </div>

                <?php endif; ?>

            </section>

        <?php endforeach; ?>

    <?php endif; ?>

    <p>
        <a href="dashboard.php" class="button">
            ← Back to Admin Dashboard
        </a>
    </p>

</main>

</body>
</html>
