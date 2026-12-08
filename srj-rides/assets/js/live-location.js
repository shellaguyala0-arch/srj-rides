
document.addEventListener('DOMContentLoaded', () => {
    const config = document.getElementById('liveLocationConfig');
    const statusBox = document.getElementById('locationStatus');

    if (!config || !statusBox || typeof L === 'undefined') {
        return;
    }

    const bookingId = config.dataset.bookingId;
    const role = config.dataset.role;
    const csrfToken = config.dataset.csrf;
    const mapElement = document.getElementById('liveMap');

    if (!mapElement || !bookingId || !role || !csrfToken) {
        statusBox.textContent = 'Live tracking configuration is incomplete.';
        return;
    }

    const map = L.map('liveMap').setView([12.6863, 124.1263], 14);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const markers = {};
    const mapPoints = [];

    let lastAttemptAt = 0;
    let firstLocation = true;
    let hasFittedMap = false;
    let hasFittedDriverPickup = false;
    let isLoadingLocations = false;

    let routeLayer = null;
    let pickupRouteLayer = null;

    let lastPickupRouteAt = 0;
    let lastRoutedDriverPosition = null;
    let isLoadingPickupRoute = false;

    const ARRIVAL_DISTANCE_METERS = 100;

    let gpsStatus = 'Waiting for GPS location...';
    let sharedStatus = 'Waiting for the other person...';

    function setStatus() {
        statusBox.textContent = gpsStatus + ' ' + sharedStatus;
    }

    function validCoordinates(lat, lng) {
        return Number.isFinite(lat) &&
            Number.isFinite(lng) &&
            lat >= -90 &&
            lat <= 90 &&
            lng >= -180 &&
            lng <= 180;
    }

    function readCoordinate(value) {
        if (value === undefined || value === null || String(value).trim() === '') {
            return NaN;
        }

        return Number(value);
    }

    function formatTime(date = new Date()) {
        return date.toLocaleTimeString('en-PH', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: true
        });
    }

    function calculateDistanceMeters(lat1, lng1, lat2, lng2) {
        const earthRadius = 6371000;
        const toRadians = degrees => degrees * Math.PI / 180;

        const dLat = toRadians(lat2 - lat1);
        const dLng = toRadians(lng2 - lng1);

        const a =
            Math.sin(dLat / 2) ** 2 +
            Math.cos(toRadians(lat1)) *
            Math.cos(toRadians(lat2)) *
            Math.sin(dLng / 2) ** 2;

        return earthRadius * 2 *
            Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function addFixedMarker(latitude, longitude, title, description) {
        const lat = readCoordinate(latitude);
        const lng = readCoordinate(longitude);

        if (!validCoordinates(lat, lng)) {
            return;
        }

        const marker = L.marker([lat, lng])
            .addTo(map)
            .bindPopup(`<strong>${title}</strong><br>${description}`);

        mapPoints.push(marker.getLatLng());
    }

    // Read pickup and destination coordinates.
    const pickupLat = readCoordinate(config.dataset.pickupLat);
    const pickupLng = readCoordinate(config.dataset.pickupLng);

    const destinationLat = readCoordinate(config.dataset.destinationLat);
    const destinationLng = readCoordinate(config.dataset.destinationLng);

    const hasPickupCoordinates = validCoordinates(pickupLat, pickupLng);

    const hasDestinationCoordinates = validCoordinates(
        destinationLat,
        destinationLng
    );

    // Add pickup marker.
    if (hasPickupCoordinates) {
        addFixedMarker(
            pickupLat,
            pickupLng,
            'Pickup Location',
            'Student pickup point'
        );
    }

    // Add destination marker.
    if (hasDestinationCoordinates) {
        addFixedMarker(
            destinationLat,
            destinationLng,
            'Destination',
            'Trip destination'
        );
    }

    // Fit the map to fixed locations.
    if (mapPoints.length > 1) {
        map.fitBounds(L.latLngBounds(mapPoints), {
            padding: [40, 40],
            maxZoom: 16
        });

        hasFittedMap = true;

    } else if (mapPoints.length === 1) {
        map.setView(mapPoints[0], 16);
        hasFittedMap = true;
    }

    // Pickup-to-destination route information.
    const routeInfo = document.createElement('div');

    routeInfo.id = 'routeInfo';

    routeInfo.style.cssText =
        'margin-top:12px;padding:12px;background:#eef5f9;' +
        'border-radius:8px;font-size:14px;line-height:1.6;';

    routeInfo.textContent =
        hasPickupCoordinates && hasDestinationCoordinates
            ? 'Calculating road route...'
            : 'Road route unavailable. Pickup or destination coordinates are missing.';

    mapElement.after(routeInfo);

    // Driver-to-pickup route information.
    const pickupRouteInfo = document.createElement('div');

    pickupRouteInfo.id = 'pickupRouteInfo';

    pickupRouteInfo.style.cssText =
        'margin-top:10px;padding:12px;background:#fff4e5;' +
        'border-radius:8px;font-size:14px;line-height:1.6;';

    pickupRouteInfo.textContent = 'Waiting for the driver location...';

    routeInfo.after(pickupRouteInfo);

    // Driver proximity notification.
    const arrivalInfo = document.createElement('div');

    arrivalInfo.id = 'arrivalInfo';

    arrivalInfo.style.cssText =
        'margin-top:10px;padding:12px;background:#eaf7ee;' +
        'border-radius:8px;font-size:14px;line-height:1.6;' +
        'display:none;';

    pickupRouteInfo.after(arrivalInfo);

    // Calculate pickup-to-destination road route.
    async function loadRoadRoute() {
        if (!hasPickupCoordinates || !hasDestinationCoordinates) {
            return;
        }

        try {
            const url =
                `https://router.project-osrm.org/route/v1/driving/` +
                `${pickupLng},${pickupLat};${destinationLng},${destinationLat}` +
                `?overview=full&geometries=geojson`;

            const response = await fetch(url);
            const result = await response.json();

            if (
                !response.ok ||
                result.code !== 'Ok' ||
                !Array.isArray(result.routes) ||
                result.routes.length === 0
            ) {
                throw new Error(result.message || result.code || 'Unknown routing error');
            }

            const route = result.routes[0];

            if (routeLayer) {
                map.removeLayer(routeLayer);
            }

            routeLayer = L.geoJSON(route.geometry, {
                style: {
                    color: '#075374',
                    weight: 5,
                    opacity: 0.8
                }
            }).addTo(map);

            routeInfo.innerHTML =
                `<strong>Estimated Route Information</strong><br>` +
                `Distance: ${(route.distance / 1000).toFixed(2)} km<br>` +
                `Estimated travel time: ${Math.round(route.duration / 60)} minutes`;

        } catch (error) {
            console.error('Pickup-to-destination route error:', error);

            routeInfo.textContent =
                'Unable to calculate road route: ' + error.message;
        }
    }

    // Calculate and refresh driver-to-pickup road route.
    async function updateDriverPickupRoute(driverLat, driverLng) {
        if (!hasPickupCoordinates || isLoadingPickupRoute) {
            return;
        }

        const driverPosition = L.latLng(driverLat, driverLng);
        const now = Date.now();

        if (lastRoutedDriverPosition) {
            const movement = lastRoutedDriverPosition.distanceTo(driverPosition);
            const elapsed = now - lastPickupRouteAt;

            if (movement < 50 && elapsed < 15000) {
                return;
            }
        }

        isLoadingPickupRoute = true;

        pickupRouteInfo.textContent =
            'Updating driver-to-pickup route...';

        try {
            const url =
                `https://router.project-osrm.org/route/v1/driving/` +
                `${driverLng},${driverLat};${pickupLng},${pickupLat}` +
                `?overview=full&geometries=geojson`;

            const response = await fetch(url);
            const result = await response.json();

            if (
                !response.ok ||
                result.code !== 'Ok' ||
                !Array.isArray(result.routes) ||
                result.routes.length === 0
            ) {
                throw new Error(result.message || result.code || 'Unknown routing error');
            }

            const route = result.routes[0];

            if (pickupRouteLayer) {
                map.removeLayer(pickupRouteLayer);
            }

            pickupRouteLayer = L.geoJSON(route.geometry, {
                style: {
                    color: '#f59e0b',
                    weight: 5,
                    opacity: 0.9,
                    dashArray: '8, 7'
                }
            }).addTo(map);

            lastPickupRouteAt = Date.now();
            lastRoutedDriverPosition = driverPosition;

            pickupRouteInfo.innerHTML =
                `<strong>Driver to Pickup</strong><br>` +
                `Distance: ${(route.distance / 1000).toFixed(2)} km<br>` +
                `Estimated travel time: ${Math.round(route.duration / 60)} minutes`;

        } catch (error) {
            console.error('Driver pickup route error:', error);

            pickupRouteInfo.textContent =
                'Unable to calculate driver-to-pickup route. ' +
                'Will retry when the driver moves.';
        } finally {
            isLoadingPickupRoute = false;
        }
    }

    // Save the current user's GPS location.
    async function saveMyLocation(position) {
        const now = Date.now();

        if (now - lastAttemptAt < 5000) {
            return;
        }

        lastAttemptAt = now;

        const latitude = position.coords.latitude;
        const longitude = position.coords.longitude;
        const accuracy = Math.round(position.coords.accuracy);

        if (!validCoordinates(latitude, longitude)) {
            gpsStatus = 'Invalid GPS coordinates received.';
            setStatus();
            return;
        }

        const formData = new URLSearchParams({
            booking_id: bookingId,
            latitude: latitude,
            longitude: longitude,
            csrf_token: csrfToken
        });

        try {
            const response = await fetch('../api/save-location.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: formData.toString(),
                cache: 'no-store'
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                gpsStatus = result.message || 'Unable to share GPS location.';
                setStatus();
                return;
            }

            gpsStatus =
                `Your GPS is being shared. Accuracy: approximately ${accuracy} meters. ` +
                `Last sent: ${formatTime()}.`;

            setStatus();

        } catch (error) {
            gpsStatus =
                'Unable to send GPS location. Check your internet connection.';
            setStatus();
        }
    }

    // Retrieve the other person's GPS location.
    async function loadSharedLocations() {
        if (isLoadingLocations) {
            return;
        }

        isLoadingLocations = true;

        try {
            const response = await fetch(
                `../api/get-live-locations.php?booking_id=${encodeURIComponent(bookingId)}`,
                {
                    cache: 'no-store'
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {
                sharedStatus =
                    result.message || 'Unable to retrieve locations.';
                setStatus();
                return;
            }

            let otherPersonFound = false;

            result.locations.forEach(location => {
                const lat = Number(location.latitude);
                const lng = Number(location.longitude);

                if (!validCoordinates(lat, lng)) {
                    return;
                }

                const personRole = location.role;

                if (personRole !== role) {
                    otherPersonFound = true;
                }

                const label = personRole === 'STUDENT'
                    ? 'Student Live Location'
                    : 'Driver Live Location';

                const popupText =
                    `<strong>${label}</strong><br>` +
                    `Last updated: ${location.updated_at || 'Unknown'}`;

                if (!markers[personRole]) {
                    markers[personRole] = L.marker([lat, lng])
                        .addTo(map)
                        .bindPopup(popupText);
                } else {
                    markers[personRole].setLatLng([lat, lng]);
                    markers[personRole].setPopupContent(popupText);
                }

                // Update driver-to-pickup route and proximity.
                if (personRole === 'DRIVER' && hasPickupCoordinates) {
                    updateDriverPickupRoute(lat, lng);

                    const distanceToPickup = calculateDistanceMeters(
                        lat,
                        lng,
                        pickupLat,
                        pickupLng
                    );

                    if (distanceToPickup <= ARRIVAL_DISTANCE_METERS) {
                        arrivalInfo.style.display = 'block';

                        arrivalInfo.textContent =
                            'The driver is approximately ' +
                            Math.round(distanceToPickup) +
                            ' meters from the pickup location. ' +
                            'Please prepare to meet your driver.';
                    } else {
                        arrivalInfo.style.display = 'none';
                    }

                    // Adjust map to show driver and pickup point.
                    if (!hasFittedDriverPickup) {
                        const bounds = L.latLngBounds([
                            [lat, lng],
                            [pickupLat, pickupLng]
                        ]);

                        map.fitBounds(bounds, {
                            padding: [50, 50],
                            maxZoom: 16
                        });

                        hasFittedDriverPickup = true;
                        hasFittedMap = true;
                    }
                }

                if (firstLocation && !hasFittedMap) {
                    map.setView([lat, lng], 16);
                    firstLocation = false;
                    hasFittedMap = true;
                }
            });

            if (otherPersonFound) {
                sharedStatus =
                    'The other person is sharing their location.';
            } else {
                sharedStatus =
                    'Waiting for the other person to share GPS...';
            }

            setStatus();

        } catch (error) {
            console.error('Live location refresh error:', error);

            sharedStatus =
                'Unable to refresh locations. Retrying...';

            setStatus();

        } finally {
            isLoadingLocations = false;
        }
    }

    // Check browser GPS support.
    if (!navigator.geolocation) {
        gpsStatus = 'GPS is not supported by this browser.';
        setStatus();
        return;
    }

    gpsStatus = 'Please allow location access in your browser.';
    setStatus();

    // Start GPS sharing.
    navigator.geolocation.watchPosition(
        saveMyLocation,

        error => {
            if (error.code === error.PERMISSION_DENIED) {
                gpsStatus =
                    'Location permission denied. Allow location access in browser settings.';
            } else if (error.code === error.POSITION_UNAVAILABLE) {
                gpsStatus = 'Your current GPS location is unavailable.';
            } else if (error.code === error.TIMEOUT) {
                gpsStatus =
                    'GPS request timed out. Waiting for another update...';
            } else {
                gpsStatus = 'Unable to access GPS location.';
            }

            setStatus();
        },

        {
            enableHighAccuracy: true,
            maximumAge: 5000,
            timeout: 20000
        }
    );

    // Load initial pickup-to-destination route.
    loadRoadRoute();

    // Refresh shared GPS locations every five seconds.
    loadSharedLocations();

    setInterval(loadSharedLocations, 5000);
});
