<?php

session_start();

require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));

if (!in_array($role, ["applicant", "user"], true)) {
    die("Access denied.");
}

$user_id = $_SESSION["user_id"];

$business_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;


/*
|--------------------------------------------------------------------------
| Important:
| Check BOTH business ID and user ID
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT *
    FROM businesses
    WHERE id = ?
    AND user_id = ?
");

$stmt->bind_param(
    "ii",
    $business_id,
    $user_id
);

$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows !== 1) {

    die("Business not found or access denied.");

}

$business = $result->fetch_assoc();

$_SESSION["business_location_csrf"] ??= bin2hex(random_bytes(32));
$location_message = "";
$location_message_type = "success";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $csrf_token = (string) ($_POST["csrf_token"] ?? "");
    $latitude = filter_var($_POST["latitude"] ?? "", FILTER_VALIDATE_FLOAT);
    $longitude = filter_var($_POST["longitude"] ?? "", FILTER_VALIDATE_FLOAT);
    $business_address = trim((string) ($_POST["business_address"] ?? ""));
    $barangay = trim((string) ($_POST["barangay"] ?? ""));
    $municipality = trim((string) ($_POST["municipality"] ?? ""));

    if (!hash_equals($_SESSION["business_location_csrf"], $csrf_token)) {
        $location_message = "Your session expired. Refresh the page and try again.";
        $location_message_type = "error";
    } elseif ($latitude === false || $longitude === false
        || !is_finite((float) $latitude) || !is_finite((float) $longitude)
        || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180
        || ($latitude == 0.0 && $longitude == 0.0)
        || $business_address === "" || $barangay === "" || $municipality === "") {
        $location_message = "Choose a valid map location and complete the address, barangay, and municipality.";
        $location_message_type = "error";
    } else {
        $stmt = $conn->prepare("UPDATE businesses SET business_address = ?, barangay = ?, municipality = ?, latitude = ?, longitude = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("sssddii", $business_address, $barangay, $municipality, $latitude, $longitude, $business_id, $user_id);

        if ($stmt->execute()) {
            $business["business_address"] = $business_address;
            $business["barangay"] = $barangay;
            $business["municipality"] = $municipality;
            $business["latitude"] = $latitude;
            $business["longitude"] = $longitude;
            $location_message = "Business location updated.";
        } else {
            $location_message = "Unable to update the business location. Please try again.";
            $location_message_type = "error";
        }

        $stmt->close();
    }
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($business["business_name"]) ?>
        - BIZEASE
    </title>

    <link rel="stylesheet"
          href="style.css">
    <link rel="stylesheet" href="business_view.css?v=20261108-horizontal-location">
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

</head>

<body class="business-detail-page">
<div class="app-shell">
    <main class="dashboard-main">
        <div class="business-detail-actions">
            <a href="my_businesses.php">← Back to My Businesses</a>
            <a href="dashboard.php">🏠 Dashboard</a>
        </div>
        <section class="detail-hero">
            <div><p class="eyebrow">BUSINESS INFORMATION</p><h1>Business details</h1></div>
            <span class="role-chip">Applicant</span>
        </section>
        <article class="business-card business-detail-card">
            <div class="business-detail-card__top">
                <div><p class="eyebrow">REGISTERED BUSINESS</p><h2><?= htmlspecialchars($business["business_name"]) ?></h2><p>Business profile and registration details</p></div>
                <span class="status-pill"><?= htmlspecialchars(str_replace("_", " ", $business["status"])) ?></span>
            </div>
            <div class="business-details">
            <p class="business-detail">
                <strong>Business Name:</strong>
                <?= htmlspecialchars($business["business_name"]) ?>
            </p>
            <p class="business-detail">
                <strong>Owner:</strong>
                <?= htmlspecialchars($business["owner_name"]) ?>
            </p>
            <p class="business-detail">
                <strong>Business Type:</strong>
                <?= htmlspecialchars($business["business_type"]) ?>
            </p>
            <p class="business-detail">
                <strong>Barangay:</strong>
                <?= htmlspecialchars($business["barangay"]) ?>
            </p>
            <p class="business-detail">
                <strong>Municipality:</strong>
                <?= htmlspecialchars($business["municipality"]) ?>
            </p>
            <p class="business-detail">
                <strong>Contact:</strong>
                <?= htmlspecialchars($business["contact_number"]) ?>
            </p>
            <p class="business-detail">
                <strong>Email:</strong>
                <?= htmlspecialchars($business["email"]) ?>
            </p>
            <p class="business-detail">
                <strong>Capitalization:</strong>
                ₱<?= number_format($business["capitalization"], 2) ?>
            </p>
            <p class="business-detail">
                <strong>Employees:</strong>
                <?= htmlspecialchars($business["number_of_employees"]) ?>
            </p>
            <p class="business-detail wide">
                <strong>Address:</strong>
                <?= htmlspecialchars($business["business_address"]) ?>,
                <?= htmlspecialchars($business["barangay"]) ?>,
                <?= htmlspecialchars($business["municipality"]) ?>
            </p>
        </div>

        <section class="business-location-editor" aria-labelledby="business-location-title">
            <div class="business-location-heading">
                <div><p class="eyebrow">LOCATION UPDATE</p><h3 id="business-location-title">Moved your business?</h3></div>
                <span>Map pin</span>
            </div>
            <div class="business-location-layout">
                <div class="business-location-map-column">
                    <p class="business-location-help">Click the map or drag the pin to the new premises. Update the address details, then save the location.</p>
                    <div id="business-location-map" role="application" aria-label="Map for selecting the business location"></div>
                    <p id="business-location-coordinates" class="business-location-coordinates" aria-live="polite">Move the pin to set the business coordinates.</p>
                </div>
                <div class="business-location-controls">
                    <button type="button" id="business-use-current-location" class="business-location-track">Use my current location</button>
                    <p id="business-current-location-status" class="business-location-help" aria-live="polite">Allow location access to move the pin to your current position.</p>
                    <?php if ($location_message !== ""): ?>
                        <p class="business-location-message <?= htmlspecialchars($location_message_type) ?>" role="status"><?= htmlspecialchars($location_message) ?></p>
                    <?php endif; ?>
                    <form method="POST" class="business-location-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["business_location_csrf"]) ?>">
                        <div class="business-location-fields">
                            <label class="business-location-field wide">Business address
                                <input type="text" name="business_address" value="<?= htmlspecialchars($business["business_address"]) ?>" required>
                            </label>
                            <label class="business-location-field">Barangay
                                <input type="text" name="barangay" value="<?= htmlspecialchars($business["barangay"]) ?>" required>
                            </label>
                            <label class="business-location-field">Municipality / city
                                <input type="text" name="municipality" value="<?= htmlspecialchars($business["municipality"]) ?>" required>
                            </label>
                        </div>
                        <input type="hidden" name="latitude" id="business-latitude" value="<?= htmlspecialchars((string) $business["latitude"]) ?>" required>
                        <input type="hidden" name="longitude" id="business-longitude" value="<?= htmlspecialchars((string) $business["longitude"]) ?>" required>
                        <button type="submit" class="business-location-save">Save new business location</button>
                    </form>
                </div>
            </div>
        </section>

        </article>
    </main>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const savedLatitude = Number(<?= json_encode($business["latitude"]) ?>);
const savedLongitude = Number(<?= json_encode($business["longitude"]) ?>);
const defaultLocation = [10.2028, 122.9886];
const initialLocation = Number.isFinite(savedLatitude) && Number.isFinite(savedLongitude)
    && Math.abs(savedLatitude) <= 90 && Math.abs(savedLongitude) <= 180
    && (savedLatitude !== 0 || savedLongitude !== 0)
    ? [savedLatitude, savedLongitude]
    : defaultLocation;
const locationMap = L.map('business-location-map').setView(initialLocation, initialLocation === defaultLocation ? 14 : 16);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors',
    maxZoom: 19,
}).addTo(locationMap);

const latitudeInput = document.getElementById('business-latitude');
const longitudeInput = document.getElementById('business-longitude');
const coordinateStatus = document.getElementById('business-location-coordinates');
const currentLocationButton = document.getElementById('business-use-current-location');
const currentLocationStatus = document.getElementById('business-current-location-status');
const addressInput = document.querySelector('[name="business_address"]');
const barangayInput = document.querySelector('[name="barangay"]');
const municipalityInput = document.querySelector('[name="municipality"]');
const marker = L.marker(initialLocation, { draggable: true }).addTo(locationMap);
const locationOptions = { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 };
let addressLookupController = null;

const updateCoordinates = (location) => {
    const latitude = location.lat;
    const longitude = location.lng;
    latitudeInput.value = latitude.toFixed(7);
    longitudeInput.value = longitude.toFixed(7);
    coordinateStatus.textContent = `Selected location: ${latitude.toFixed(5)}, ${longitude.toFixed(5)}`;
};

const updateAddressFromLocation = async (location) => {
    if (addressLookupController) addressLookupController.abort();
    addressLookupController = new AbortController();
    const controller = addressLookupController;
    currentLocationStatus.textContent = 'Looking up the address, barangay, and municipality for the selected pin...';

    try {
        const response = await fetch(`reverse_geocode.php?lat=${encodeURIComponent(location.lat)}&lon=${encodeURIComponent(location.lng)}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Address lookup failed.');

        const parts = result.address || {};
        const barangay = parts.quarter || parts.barangay || parts.suburb || parts.village
            || parts.city_district || parts.neighbourhood || parts.hamlet || '';
        const municipality = parts.municipality || parts.town || parts.city || '';
        const street = [parts.house_number, parts.road || parts.pedestrian || parts.residential || parts.path]
            .filter(Boolean)
            .join(' ');

        addressInput.value = street || result.display_name || '';
        barangayInput.value = barangay;
        municipalityInput.value = municipality;

        const missingFields = [
            !street && !result.display_name ? 'address' : '',
            !barangay ? 'barangay' : '',
            !municipality ? 'municipality / city' : '',
        ].filter(Boolean);
        currentLocationStatus.textContent = missingFields.length
            ? `Address lookup completed. Please enter the ${missingFields.join(' and ')} manually, then verify the details.`
            : 'Address, barangay, and municipality updated from the selected location. Please verify before saving.';
    } catch (error) {
        if (error.name === 'AbortError') return;
        currentLocationStatus.textContent = 'The pin was updated, but the address lookup failed. Please enter or verify the address, barangay, and municipality manually.';
    }
};

const selectLocation = (location) => {
    updateCoordinates(location);
    updateAddressFromLocation(location);
};

marker.on('dragend', (event) => selectLocation(event.target.getLatLng()));
locationMap.on('click', (event) => {
    marker.setLatLng(event.latlng);
    selectLocation(event.latlng);
});
updateCoordinates(marker.getLatLng());

currentLocationButton.addEventListener('click', () => {
    if (!navigator.geolocation) {
        currentLocationStatus.textContent = 'This browser does not support location services. You can still select a location on the map.';
        return;
    }

    currentLocationButton.disabled = true;
    currentLocationStatus.textContent = 'Waiting for location permission...';
    navigator.geolocation.getCurrentPosition(
        (position) => {
            const { latitude, longitude, accuracy } = position.coords;
            const currentLocation = L.latLng(latitude, longitude);
            marker.setLatLng(currentLocation);
            locationMap.setView(currentLocation, 17);
            selectLocation(currentLocation);
            coordinateStatus.textContent += ` (GPS accuracy ±${Math.round(accuracy)} m)`;
            currentLocationButton.disabled = false;
        },
        (error) => {
            currentLocationStatus.textContent = error.code === error.PERMISSION_DENIED
                ? 'Location permission was not granted. Allow access and try again, or select a location on the map.'
                : 'Unable to determine your location. Check your device settings and try again, or select a location on the map.';
            currentLocationButton.disabled = false;
        },
        locationOptions
    );
});
</script>

</body>

</html>
