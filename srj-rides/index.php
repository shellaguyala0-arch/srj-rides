<?php
session_start();

if (isset($_SESSION["user_id"])) {
    $role = $_SESSION["role"] ?? "";

    if ($role === "STUDENT") {
        header("Location: student/dashboard.php");
        exit;
    }

    if ($role === "DRIVER") {
        header("Location: driver/dashboard.php");
        exit;
    }

    if ($role === "ADMIN") {
        header("Location: admin/dashboard.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#102B4E">
    <title>SRJ RIDE | Your Ride. Your Time.</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<nav class="navbar">
    <a href="index.php" class="logo">
        SRJ <span>RIDE</span>
    </a>

    <div class="nav-links">
        <a href="login.php" class="login-link">Log In</a>
        <a href="register.php" class="nav-button">Get Started</a>
    </div>
</nav>

<main class="hero">
    <section class="hero-content">
        <span class="eyebrow">
            STUDENT TRANSPORTATION MADE EASIER
        </span>

        <h1>
            Your ride.<br>
            <span>Your time.</span>
        </h1>

        <p>
            Ride-sharing app for Students with transport update and guaranteed booking.
        </p>

        <div class="hero-actions">
            <a href="register.php" class="primary-button">
                GET STARTED
                <span>→</span>
            </a>

            <a href="login.php" class="secondary-button">
                I HAVE AN ACCOUNT
            </a>
        </div>

        <div class="hero-note">
            <span class="note-icon">✓</span>
            Convenient student transportation
        </div>
    </section>

    <section class="hero-visual">
        <div class="visual-circle circle-one"></div>
        <div class="visual-circle circle-two"></div>

        <div class="ride-card">
            <div class="ride-card-top">
                <div class="ride-logo">SRJ</div>
                <span class="ride-status">
                    <span class="status-dot"></span>
                    READY TO RIDE
                </span>
            </div>

            <div class="ride-illustration">
                <div class="road-line"></div>
                <div class="location-pin">●</div>
                <div class="tricycle">
                    🛺
                </div>
                <div class="destination-pin">●</div>
            </div>

            <div class="ride-card-bottom">
                <div>
                    <strong>Your journey starts here.</strong>
                    <p>Safe. Convenient. Reliable.</p>
                </div>
                <span class="yellow-arrow">→</span>
            </div>
        </div>

        <div class="floating-label label-top">
            <span>📍</span>
            Easy Booking
        </div>

        <div class="floating-label label-bottom">
            <span>🛺</span>
            Reliable Rides
        </div>
    </section>
</main>

<footer class="footer">
    <p>© <?php echo date("Y"); ?> SRJ RIDE. All rights reserved.</p>
    <p>Your ride. Your time.</p>
</footer>

</body>
</html>
