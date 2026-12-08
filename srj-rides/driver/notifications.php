
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['DRIVER']);

date_default_timezone_set('Asia/Manila');

$userId = (int) $_SESSION['user_id'];

/**
 * Display notification cards.
 */
function renderDriverNotifications(array $notifications): string
{
    ob_start();

    if (empty($notifications)): ?>

        <div class="empty">
            <h3>No notifications yet</h3>
            <p>New ride request alerts will appear here.</p>
        </div>

    <?php else:

        foreach ($notifications as $notification): ?>

            <section class="notification-card <?= (int) $notification['is_read'] === 0 ? 'unread' : '' ?>">

                <?php if ((int) $notification['is_read'] === 0): ?>
                    <span class="unread-label">NEW</span>
                <?php endif; ?>

                <h3><?= e($notification['title']) ?></h3>

                <div class="notification-message">
                    <?= nl2br(e($notification['message'])) ?>
                </div>

                <div class="notification-date">
                    <?= e(date(
                        'M d, Y h:i A',
                        strtotime($notification['created_at'])
                    )) ?>
                </div>

                <?php if ((int) $notification['is_read'] === 0): ?>

                    <form method="POST">
                        <input type="hidden" name="csrf_token"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden" name="action"
                               value="mark_read">

                        <input type="hidden" name="notification_id"
                               value="<?= (int) $notification['id'] ?>">

                        <button type="submit" class="button read-button">
                            Mark as Read
                        </button>
                    </form>

                <?php endif; ?>

            </section>

        <?php endforeach;

    endif;

    return ob_get_clean();
}

// Handle mark-as-read actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        http_response_code(403);
        exit('Invalid security token. Please refresh the page.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {

        $notificationId = filter_var(
            $_POST['notification_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($notificationId) {
            $stmt = $pdo->prepare("
                UPDATE notifications
                SET is_read = 1
                WHERE id = ?
                  AND user_id = ?
            ");

            $stmt->execute([$notificationId, $userId]);
        }

    } elseif ($action === 'mark_all_read') {

        $stmt = $pdo->prepare("
            UPDATE notifications
            SET is_read = 1
            WHERE user_id = ?
              AND is_read = 0
        ");

        $stmt->execute([$userId]);

    } else {
        http_response_code(400);
        exit('Invalid notification action.');
    }

    header('Location: notifications.php?updated=1');
    exit;
}

// Get the latest notifications.
function getDriverNotifications(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare("
        SELECT id, title, message, is_read, created_at
        FROM notifications
        WHERE user_id = ?
        ORDER BY created_at DESC
    ");

    $stmt->execute([$userId]);

    return $stmt->fetchAll();
}

// Get unread notification count.
function getDriverUnreadCount(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ?
          AND is_read = 0
    ");

    $stmt->execute([$userId]);

    return (int) $stmt->fetchColumn();
}

// AJAX refresh: return updated notifications without reloading.
if (isset($_GET['refresh']) && $_GET['refresh'] === '1') {

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $notifications = getDriverNotifications($pdo, $userId);
    $unreadCount = getDriverUnreadCount($pdo, $userId);

    echo json_encode([
        'success' => true,
        'unread_count' => $unreadCount,
        'html' => renderDriverNotifications($notifications)
    ]);

    exit;
}

// Initial page load.
$notifications = getDriverNotifications($pdo, $userId);
$unreadCount = getDriverUnreadCount($pdo, $userId);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Driver Notifications | SRJ RIDE</title>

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
            padding: 20px;
        }

        .container {
            max-width: 900px;
            margin: 30px auto;
            padding: 20px;
        }

        .notification-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 14px;
            box-shadow: 0 4px 15px #0000000d;
            border-left: 5px solid #d5e1eb;
        }

        .notification-card.unread {
            border-left-color: #f5b82e;
            background: #fffdf7;
        }

        .notification-card h3 {
            margin-top: 0;
            color: #073b63;
        }

        .notification-message {
            line-height: 1.6;
            color: #475569;
        }

        .notification-date {
            color: #94a3b8;
            font-size: 13px;
            margin-top: 12px;
        }

        .unread-label {
            display: inline-block;
            background: #fff0c2;
            color: #805900;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .button {
            display: inline-block;
            padding: 10px 15px;
            background: #f5b82e;
            color: #17324d;
            text-decoration: none;
            border: none;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
        }

        .read-button {
            background: #075b91;
            color: white;
            margin-top: 12px;
        }

        .top-actions {
            margin: 20px 0;
        }

        .empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 13px;
        }

        .success {
            background: #e8f7ed;
            color: #237a3b;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 18px;
        }
    </style>
</head>

<body>

<header>
    <h2>SRJ RIDE</h2>
    <p>Driver Notifications</p>
</header>

<main class="container">

    <h1>Notifications</h1>

    <p>
        You have
        <strong id="unreadCount"><?= $unreadCount ?></strong>
        unread notification(s).
    </p>

    <?php if (isset($_GET['updated'])): ?>
        <div class="success">
            Notification list updated successfully.
        </div>
    <?php endif; ?>

    <div class="top-actions" id="markAllActions"
         <?= $unreadCount === 0 ? 'hidden' : '' ?>>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <input type="hidden" name="action"
                   value="mark_all_read">

            <button type="submit" class="button">
                Mark All as Read
            </button>

        </form>

    </div>

    <div id="notificationList">
        <?= renderDriverNotifications($notifications) ?>
    </div>

    <p>
        <a href="ride-requests.php" class="button">
            View Ride Requests
        </a>

        <a href="dashboard.php" class="button">
            Back to Dashboard
        </a>
    </p>

</main>

<script>
    async function refreshNotifications() {
        try {
            const response = await fetch(
                'notifications.php?refresh=1',
                {
                    method: 'GET',
                    cache: 'no-store'
                }
            );

            if (!response.ok) {
                return;
            }

            const data = await response.json();

            if (!data.success) {
                return;
            }

            document.getElementById('unreadCount').textContent =
                data.unread_count;

            document.getElementById('notificationList').innerHTML =
                data.html;

            document.getElementById('markAllActions').hidden =
                data.unread_count === 0;

        } catch (error) {
            console.error('Unable to refresh notifications:', error);
        }
    }

    // Check for new notifications every 5 seconds.
    setInterval(refreshNotifications, 5000);
</script>

</body>
</html>
