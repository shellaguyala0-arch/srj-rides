
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['STUDENT']);

date_default_timezone_set('Asia/Manila');

$fullName = $_SESSION['full_name'] ?? 'Student';
$minimumPickupTime = date('Y-m-d\TH:i');

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a Ride | SRJ RIDE</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #17324d;
        }

        .header {
            background: #073b63;
            color: white;
            padding: 20px;
        }

        .header a {
            color: white;
            text-decoration: none;
        }

        .container {
            max-width: 650px;
            margin: 35px auto;
            padding: 20px;
        }

        .booking-card {
            background: white;
            padding: 28px;
            border-radius: 16px;
            box-shadow: 0 4px 15px #0000000d;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }

        .form-group input {
            width: 100%;
            box-sizing: border-box;
            padding: 13px;
            border: 1px solid #d5deea;
            border-radius: 9px;
            font-size: 15px;
        }

        .fare-card {
            background: #edf5fc;
            padding: 18px;
            border-radius: 10px;
            margin: 20px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .fare {
            color: #073b63;
            font-size: 25px;
            font-weight: bold;
        }

        .submit-button {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 9px;
            background: #f5b82e;
            color: #17324d;
            font-weight: bold;
            font-size: 16px;
            cursor: pointer;
        }

        .back-link {
            display: inline-block;
            margin-top: 18px;
            color: #075b91;
            text-decoration: none;
        }
    </style>
</head>
<body>

<header class="header">
    <h2>SRJ RIDE</h2>
    <p>Book a Ride</p>
</header>

<main class="container">
    <section class="booking-card">

        <h1>Where would you like to go?</h1>
        <p>Hello, <?= e($fullName) ?>! Enter your trip details below.</p>


        <?php if (!empty($_SESSION['booking_errors'])): ?>
            <div style="background:#fff0f0;color:#a32121;padding:12px;border-radius:8px;margin:15px 0;">
                <?php foreach ($_SESSION['booking_errors'] as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
            <?php unset($_SESSION['booking_errors']); ?>
        <?php endif; ?>

        <form method="POST" action="request-ride.php">

            <input type="hidden" name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label for="pickup_location">Pickup Location</label>
                <input
                    type="text"
                    id="pickup_location"
                    name="pickup_location"
                    placeholder="Example: Brgy. Inararan, Bulan, Sorsogon"
                    maxlength="255"
                    required
                >
            </div>

            <div class="form-group">
                <label for="destination">Destination</label>
                <input
                    type="text"
                    id="destination"
                    name="destination"
                    placeholder="Example: SorSU Bulan Campus"
                    maxlength="255"
                    required
                >
            </div>

            <div class="form-group">
                <label for="pickup_time">Pickup Date and Time</label>
                <input
                    type="datetime-local"
                    id="pickup_time"
                    name="pickup_time"
                    min="<?= e($minimumPickupTime) ?>"
                    required
                >
            </div>

                        
            <div class="fare-card">
                <div>
                    <strong>Estimated Fare (₱)</strong>
                    <p style="margin:5px 0 0;color:#64748b;">
                        Enter your proposed fare
                    </p>
                </div>

                <input
                    type="number"
                    id="estimated_fare"
                    name="estimated_fare"
                    value="35.00"
                    min="1"
                    max="10000"
                    step="0.01"
                    required
                    style="width:120px;padding:12px;border:1px solid #d5deea;border-radius:9px;font-size:18px;font-weight:bold;"
                >
            </div>

            <button type="submit" class="submit-button">
                Request a Ride
            </button>

        </form>

        <a href="dashboard.php" class="back-link">
            ← Back to Dashboard
        </a>

    </section>
</main>

</body>
</html>
