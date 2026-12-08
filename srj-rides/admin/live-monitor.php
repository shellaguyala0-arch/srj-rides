
<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['ADMIN']);

function getActiveRides(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            b.id,
            b.pickup_location,
            b.destination,
            b.status,
            b.pickup_time,
            b.created_at,

            student.full_name AS student_name,
            driver.full_name AS driver_name,

            sl.latitude AS student_latitude,
            sl.longitude AS student_longitude,
            sl.updated_at AS student_updated_at,

            dl.latitude AS driver_latitude,
            dl.longitude AS driver_longitude,
            dl.updated_at AS driver_updated_at

        FROM bookings b

        INNER JOIN users student
            ON student.id = b.student_id

        LEFT JOIN users driver
            ON driver.id = b.driver_id

        LEFT JOIN booking_live_locations sl
            ON sl.booking_id = b.id
            AND sl.user_id = b.student_id

        LEFT JOIN booking_live_locations dl
            ON dl.booking_id = b.id
            AND dl.user_id = b.driver_id

        WHERE b.status IN ('DRIVER_ASSIGNED', 'IN_PROGRESS')

        ORDER BY b.created_at DESC
    ");

    return $stmt->fetchAll();
}

// Data endpoint for automatic map updates
if (isset($_GET['data'])) {
    header('Content-Type: application/json; charset=utf-8');

    try {
        $rides = getActiveRides($pdo);

        echo json_encode(
            $rides,
            JSON_HEX_TAG |
            JSON_HEX_APOS |
            JSON_HEX_QUOT |
            JSON_HEX_AMP
        );
    } catch (Throwable $e) {
        error_log($e->getMessage());

        http_response_code(500);

        echo json_encode([
            'error' => 'Unable to load live ride information.'
        ]);
    }

    exit;
}

$initialRides = getActiveRides($pdo);

$initialJson = json_encode(
    $initialRides,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP
);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Live Ride Monitoring | SRJ RIDE</title>

    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    >

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f4f7fb;
            color: #17324d;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1400px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 22px;
        }

        h1 {
            margin: 0 0 7px;
            font-size: 27px;
        }

        .subtitle {
            color: #718096;
            margin: 0;
        }

        .back-link {
            display: inline-block;
            padding: 11px 16px;
            background: #073b63;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: bold;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }

        .summary-card {
            background: white;
            padding: 18px;
            border-radius: 12px;
            box-shadow: 0 3px 12px #0000000d;
        }

        .summary-card span {
            display: block;
            color: #718096;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .summary-card strong {
            font-size: 25px;
        }

        .monitor-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.7fr) minmax(280px, 1fr);
            gap: 18px;
        }

        .panel {
            background: white;
            border-radius: 12px;
            padding: 18px;
            box-shadow: 0 3px 12px #0000000d;
        }

        .panel h2 {
            font-size: 18px;
            margin: 0 0 15px;
        }

        #map {
            height: 550px;
            width: 100%;
            border-radius: 10px;
            z-index: 1;
        }

        .legend {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 14px;
            color: #52647a;
            font-size: 13px;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .dot {
            width: 11px;
            height: 11px;
            display: inline-block;
            border-radius: 50%;
        }

        .student-dot {
            background: #2563eb;
        }

        .driver-dot {
            background: #16a36a;
        }

        .ride-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
            max-height: 550px;
            overflow-y: auto;
        }

        .ride-card {
            border: 1px solid #e5eaf1;
            border-radius: 10px;
            padding: 14px;
        }

        .ride-card h3 {
            margin: 0 0 9px;
            font-size: 15px;
        }

        .ride-card p {
            margin: 6px 0;
            color: #52647a;
            font-size: 13px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .ride-status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            background: #dbeafe;
            color: #1d4ed8;
            font-size: 11px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .ride-status.progress {
            background: #e0e7ff;
            color: #4338ca;
        }

        .location-status {
            color: #718096;
            font-size: 12px;
            margin-top: 10px;
            line-height: 1.5;
        }

        .empty {
            text-align: center;
            color: #718096;
            padding: 35px 15px;
            line-height: 1.6;
        }

        .refresh-info {
            color: #718096;
            font-size: 12px;
            margin-top: 13px;
        }

        @media (max-width: 900px) {
            .monitor-layout {
                grid-template-columns: 1fr;
            }

            #map {
                height: 420px;
            }

            .ride-list {
                max-height: none;
            }
        }

        @media (max-width: 600px) {
            body {
                padding: 15px;
            }

            .summary {
                grid-template-columns: 1fr;
            }

            #map {
                height: 350px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <div>
            <h1>Live Ride Monitoring</h1>
            <p class="subtitle">
                Monitor active bookings and shared GPS locations.
            </p>
        </div>

        <a href="dashboard.php" class="back-link">
            Back to Dashboard
        </a>
    </div>

    <div class="summary">

        <div class="summary-card">
            <span>Active Rides</span>
            <strong id="activeCount">0</strong>
        </div>

        <div class="summary-card">
            <span>Drivers Sharing Location</span>
            <strong id="driverCount">0</strong>
        </div>

        <div class="summary-card">
            <span>Students Sharing Location</span>
            <strong id="studentCount">0</strong>
        </div>

    </div>

    <div class="monitor-layout">

        <section class="panel">

            <h2>Live GPS Map</h2>

            <div id="map"></div>

            <div class="legend">

                <div class="legend-item">
                    <span class="dot student-dot"></span>
                    Student
                </div>

                <div class="legend-item">
                    <span class="dot driver-dot"></span>
                    Driver
                </div>

            </div>

            <p class="refresh-info" id="lastUpdated">
                Loading location information...
            </p>

        </section>

        <section class="panel">

            <h2>Active Bookings</h2>

            <div class="ride-list" id="rideList">
                <div class="empty">
                    Loading active rides...
                </div>
            </div>

        </section>

    </div>

</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
    const initialRides = <?= $initialJson ?: '[]' ?>;

    const map = L.map('map').setView([12, 122], 5);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const markers = {};
    const routeLines = {};

    let hasInitialBounds = false;

    function validLocation(latitude, longitude) {
        const lat = Number(latitude);
        const lng = Number(longitude);

        return Number.isFinite(lat) &&
            Number.isFinite(lng) &&
            lat >= -90 &&
            lat <= 90 &&
            lng >= -180 &&
            lng <= 180;
    }

    function createPopup(title, ride) {
        const content = document.createElement('div');

        const heading = document.createElement('strong');
        heading.textContent = title;

        const booking = document.createElement('p');
        booking.textContent = 'Booking #' + ride.id;

        const person = document.createElement('p');
        person.textContent = title === 'Driver Location'
            ? 'Driver: ' + (ride.driver_name || 'Not assigned')
            : 'Student: ' + ride.student_name;

        content.appendChild(heading);
        content.appendChild(booking);
        content.appendChild(person);

        return content;
    }

    function updateMarker(key, latitude, longitude, title, ride, color) {
        const position = [
            Number(latitude),
            Number(longitude)
        ];

        if (!markers[key]) {
            markers[key] = L.circleMarker(position, {
                radius: 9,
                color: color,
                fillColor: color,
                fillOpacity: 0.9,
                weight: 2
            }).addTo(map);
        } else {
            markers[key].setLatLng(position);
        }

        markers[key].bindPopup(createPopup(title, ride));
    }

    function removeMissingMarkers(activeKeys) {
        Object.keys(markers).forEach(key => {
            if (!activeKeys.has(key)) {
                map.removeLayer(markers[key]);
                delete markers[key];
            }
        });

        Object.keys(routeLines).forEach(key => {
            if (!activeKeys.has(key)) {
                map.removeLayer(routeLines[key]);
                delete routeLines[key];
            }
        });
    }

    function createTextElement(tag, className, value) {
        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        element.textContent = value;

        return element;
    }

    function renderRideList(rides) {
        const list = document.getElementById('rideList');
        list.replaceChildren();

        if (!rides.length) {
            list.appendChild(
                createTextElement(
                    'div',
                    'empty',
                    'There are currently no active rides.'
                )
            );

            return;
        }

        rides.forEach(ride => {
            const card = document.createElement('div');
            card.className = 'ride-card';

            const heading = createTextElement(
                'h3',
                '',
                'Booking #' + ride.id
            );

            const status = createTextElement(
                'span',
                'ride-status' +
                    (ride.status === 'IN_PROGRESS' ? ' progress' : ''),
                ride.status.replaceAll('_', ' ')
            );

            const student = createTextElement(
                'p',
                '',
                'Student: ' + ride.student_name
            );

            const driver = createTextElement(
                'p',
                '',
                'Driver: ' + (ride.driver_name || 'Not assigned')
            );

            const pickup = createTextElement(
                'p',
                '',
                'Pickup: ' + ride.pickup_location
            );

            const destination = createTextElement(
                'p',
                '',
                'Destination: ' + ride.destination
            );

            const studentLocation = validLocation(
                ride.student_latitude,
                ride.student_longitude
            );

            const driverLocation = validLocation(
                ride.driver_latitude,
                ride.driver_longitude
            );

            const locationText =
                'Student GPS: ' + (studentLocation ? 'Available' : 'Waiting') +
                ' | Driver GPS: ' + (driverLocation ? 'Available' : 'Waiting');

            const location = createTextElement(
                'div',
                'location-status',
                locationText
            );

            card.append(
                heading,
                status,
                student,
                driver,
                pickup,
                destination,
                location
            );

            list.appendChild(card);
        });
    }

    function renderRides(rides) {
        const activeKeys = new Set();
        const bounds = [];

        let driverCount = 0;
        let studentCount = 0;

        rides.forEach(ride => {
            const studentValid = validLocation(
                ride.student_latitude,
                ride.student_longitude
            );

            const driverValid = validLocation(
                ride.driver_latitude,
                ride.driver_longitude
            );

            if (studentValid) {
                const key = ride.id + '-student';

                activeKeys.add(key);
                studentCount++;

                updateMarker(
                    key,
                    ride.student_latitude,
                    ride.student_longitude,
                    'Student Location',
                    ride,
                    '#2563eb'
                );

                bounds.push([
                    Number(ride.student_latitude),
                    Number(ride.student_longitude)
                ]);
            }

            if (driverValid) {
                const key = ride.id + '-driver';

                activeKeys.add(key);
                driverCount++;

                updateMarker(
                    key,
                    ride.driver_latitude,
                    ride.driver_longitude,
                    'Driver Location',
                    ride,
                    '#16a36a'
                );

                bounds.push([
                    Number(ride.driver_latitude),
                    Number(ride.driver_longitude)
                ]);
            }

            const routeKey = ride.id + '-route';

            if (studentValid && driverValid) {
                activeKeys.add(routeKey);

                const positions = [
                    [
                        Number(ride.student_latitude),
                        Number(ride.student_longitude)
                    ],
                    [
                        Number(ride.driver_latitude),
                        Number(ride.driver_longitude)
                    ]
                ];

                if (!routeLines[routeKey]) {
                    routeLines[routeKey] = L.polyline(positions, {
                        color: '#64748b',
                        weight: 3,
                        dashArray: '7, 7'
                    }).addTo(map);
                } else {
                    routeLines[routeKey].setLatLngs(positions);
                }
            }
        });

        removeMissingMarkers(activeKeys);

        document.getElementById('activeCount').textContent = rides.length;
        document.getElementById('driverCount').textContent = driverCount;
        document.getElementById('studentCount').textContent = studentCount;

        renderRideList(rides);

        if (bounds.length && !hasInitialBounds) {
            map.fitBounds(bounds, {
                padding: [40, 40],
                maxZoom: 16
            });

            hasInitialBounds = true;
        }

        document.getElementById('lastUpdated').textContent =
            'Last updated: ' + new Date().toLocaleTimeString();
    }

    async function refreshRides() {
        try {
            const response = await fetch(
                'live-monitor.php?data=1',
                { cache: 'no-store' }
            );

            if (!response.ok) {
                throw new Error('Unable to retrieve live ride information.');
            }

            const rides = await response.json();

            if (!Array.isArray(rides)) {
                throw new Error('Invalid live ride response.');
            }

            renderRides(rides);

        } catch (error) {
            document.getElementById('lastUpdated').textContent =
                'Unable to refresh locations. Retrying shortly.';
        }
    }

    renderRides(initialRides);

    // Refresh location data every five seconds.
    setInterval(refreshRides, 5000);
</script>

</body>
</html>
