
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

$search = trim($_GET['search'] ?? '');
$action = trim($_GET['action'] ?? '');

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(
        CAST(al.id AS CHAR) LIKE :log_id
        OR al.action LIKE :log_action
        OR al.description LIKE :description
        OR u.full_name LIKE :user_name
        OR u.email LIKE :user_email
    )";

    $value = '%' . $search . '%';

    $params['log_id'] = $value;
    $params['log_action'] = $value;
    $params['description'] = $value;
    $params['user_name'] = $value;
    $params['user_email'] = $value;
}

if ($action !== '') {
    $where[] = 'al.action = :selected_action';
    $params['selected_action'] = $action;
}

$whereSql = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM activity_logs al
    LEFT JOIN users u ON u.id = al.user_id
    $whereSql
");

$countStmt->execute($params);
$totalLogs = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalLogs / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$stmt = $pdo->prepare("
    SELECT
        al.id,
        al.user_id,
        al.action,
        al.description,
        al.created_at,
        u.full_name,
        u.email,
        u.role
    FROM activity_logs al
    LEFT JOIN users u ON u.id = al.user_id
    $whereSql
    ORDER BY al.created_at DESC, al.id DESC
    LIMIT $perPage OFFSET $offset
");

$stmt->execute($params);
$logs = $stmt->fetchAll();

$actions = $pdo->query("
    SELECT DISTINCT action
    FROM activity_logs
    WHERE action IS NOT NULL
      AND action <> ''
    ORDER BY action ASC
")->fetchAll(PDO::FETCH_COLUMN);

function log_date($value): string
{
    if (empty($value)) {
        return 'Not available';
    }

    try {
        return (new DateTime($value))->format('M d, Y h:i:s A');
    } catch (Throwable $e) {
        return 'Not available';
    }
}

$queryParams = [
    'search' => $search,
    'action' => $action
];

$pageUrl = function (int $number) use ($queryParams): string {
    return 'activity-logs.php?' . http_build_query(
        array_merge($queryParams, ['page' => $number])
    );
};

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Activity Logs | SRJ RIDE</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f4f7fb;
            color: #172b4d;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1250px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 24px;
        }

        h1 {
            margin: 0 0 7px;
            font-size: 27px;
        }

        .subtitle {
            margin: 0;
            color: #718096;
        }

        .back-link {
            display: inline-block;
            padding: 11px 16px;
            border-radius: 8px;
            background: #0b426b;
            color: white;
            text-decoration: none;
            font-weight: bold;
        }

        .summary {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px rgba(20, 45, 75, .05);
        }

        .summary span {
            display: block;
            color: #718096;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .summary strong {
            font-size: 27px;
        }

        .panel {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(20, 45, 75, .05);
        }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .filters input,
        .filters select {
            min-height: 42px;
            padding: 10px 12px;
            border: 1px solid #d8e0eb;
            border-radius: 8px;
            font-size: 14px;
        }

        .filters input {
            flex: 1;
            min-width: 220px;
        }

        .filters button {
            border: none;
            border-radius: 8px;
            padding: 10px 18px;
            background: #f2ad24;
            color: #172b4d;
            font-weight: bold;
            cursor: pointer;
        }

        .reset-link {
            display: inline-flex;
            align-items: center;
            padding: 10px;
            color: #52647a;
            text-decoration: none;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        th, td {
            padding: 14px 12px;
            text-align: left;
            vertical-align: top;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        th {
            background: #f8fafc;
            color: #718096;
            font-size: 12px;
            text-transform: uppercase;
        }

        .action-label {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            background: #e0e7ff;
            color: #3730a3;
            font-size: 11px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .muted {
            display: block;
            color: #718096;
            margin-top: 5px;
            line-height: 1.5;
        }

        .description {
            max-width: 450px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .empty {
            padding: 35px;
            text-align: center;
            color: #718096;
        }

        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
        }

        .pagination-links {
            display: flex;
            gap: 7px;
        }

        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border: 1px solid #d8e0eb;
            border-radius: 7px;
            color: #0b426b;
            text-decoration: none;
            font-size: 13px;
        }

        .pagination .current {
            background: #0b426b;
            border-color: #0b426b;
            color: white;
        }

        .pagination .disabled {
            color: #a0aec0;
            pointer-events: none;
        }

        @media (max-width: 600px) {
            body {
                padding: 15px;
            }

            .panel {
                padding: 14px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <div>
            <h1>Activity Logs</h1>
            <p class="subtitle">
                Monitor recorded activities and actions in SRJ RIDE.
            </p>
        </div>

        <a href="dashboard.php" class="back-link">
            Back to Dashboard
        </a>
    </div>

    <div class="summary">
        <span>Total Recorded Activities</span>
        <strong><?= number_format($totalLogs) ?></strong>
    </div>

    <div class="panel">

        <form method="GET" class="filters">

            <input
                type="text"
                name="search"
                placeholder="Search user, action, description or log ID..."
                value="<?= e($search) ?>"
            >

            <select name="action">
                <option value="">All Actions</option>

                <?php foreach ($actions as $availableAction): ?>
                    <option
                        value="<?= e($availableAction) ?>"
                        <?= $action === $availableAction ? 'selected' : '' ?>
                    >
                        <?= e($availableAction) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Search</button>

            <a href="activity-logs.php" class="reset-link">
                Reset
            </a>

        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Log ID</th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>Date and Time</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$logs): ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No activity logs found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($logs as $log): ?>

                        <tr>
                            <td>
                                #<?= (int) $log['id'] ?>
                            </td>

                            <td>
                                <strong>
                                    <?= e($log['full_name'] ?? 'Unknown / Deleted User') ?>
                                </strong>

                                <?php if (!empty($log['email'])): ?>
                                    <span class="muted">
                                        <?= e($log['email']) ?>
                                    </span>
                                <?php endif; ?>

                                <?php if ($log['user_id'] !== null): ?>
                                    <span class="muted">
                                        User ID: <?= (int) $log['user_id'] ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= e($log['role'] ?? 'System / Unknown') ?>
                            </td>

                            <td>
                                <span class="action-label">
                                    <?= e($log['action']) ?>
                                </span>
                            </td>

                            <td class="description">
                                <?= e($log['description'] ?? 'No description') ?>
                            </td>

                            <td>
                                <?= e(log_date($log['created_at'])) ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>
        </div>

        <div class="pagination">

            <div>
                Showing
                <?= $totalLogs > 0 ? $offset + 1 : 0 ?>
                to
                <?= min($offset + $perPage, $totalLogs) ?>
                of <?= number_format($totalLogs) ?> activities
            </div>

            <div class="pagination-links">

                <?php if ($page > 1): ?>
                    <a href="<?= e($pageUrl($page - 1)) ?>">Previous</a>
                <?php else: ?>
                    <span class="disabled">Previous</span>
                <?php endif; ?>

                <span class="current">
                    <?= $page ?> / <?= $totalPages ?>
                </span>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= e($pageUrl($page + 1)) ?>">Next</a>
                <?php else: ?>
                    <span class="disabled">Next</span>
                <?php endif; ?>

            </div>

        </div>

    </div>

</div>

</body>
</html>
