<?php

session_start();

require_once "db.php";

/*
|--------------------------------------------------------------------------
| Make sure the user is logged in
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| Only applicants can register a business
|--------------------------------------------------------------------------
*/

if ($_SESSION["role"] !== "applicant") {
    die("Access denied. Only applicants can register a business.");
}


$message = "";


/*
|--------------------------------------------------------------------------
| Process form
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $user_id = $_SESSION["user_id"];

    $business_name = trim($_POST["business_name"]);
    $owner_name = trim($_POST["owner_name"]);
    $business_type = trim($_POST["business_type"]);

    $business_address = trim($_POST["business_address"]);
    $barangay = trim($_POST["barangay"]);
    $municipality = trim($_POST["municipality"]);

    $contact_number = trim($_POST["contact_number"]);
    $email = trim($_POST["email"]);

    $capitalization = (float) $_POST["capitalization"];
    $number_of_employees = (int) $_POST["number_of_employees"];
    $latitude = isset($_POST["latitude"]) ? (float) $_POST["latitude"] : 0;
    $longitude = isset($_POST["longitude"]) ? (float) $_POST["longitude"] : 0;

    if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180 || ($latitude === 0.0 && $longitude === 0.0)) {
        $message = "Please use the location button before saving the business.";
    } else {


    /*
    |--------------------------------------------------------------------------
    | Insert business
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        INSERT INTO businesses
        (
            user_id,
            business_name,
            owner_name,
            business_type,
            business_address,
            barangay,
            municipality,
            contact_number,
            email,
            capitalization,
            number_of_employees,
            latitude,
            longitude
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "issssssssdidd",
        $user_id,
        $business_name,
        $owner_name,
        $business_type,
        $business_address,
        $barangay,
        $municipality,
        $contact_number,
        $email,
        $capitalization,
        $number_of_employees,
        $latitude,
        $longitude
    );


    if ($stmt->execute()) {
        $stmt->close();
        header("Location: my_businesses.php");
        exit;

    } else {

        $message = "Error registering business: " . $stmt->error;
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

    <title>Business Registration - BIZEASE</title>

    <link rel="stylesheet"
          href="style.css?v=20261108-registration-width">
    <style>
        .registration-back { display:inline-flex; align-items:center; min-height:36px; margin-bottom:22px; padding:0 12px; border:1px solid rgba(255,255,255,.45); border-radius:8px; color:#fff; background:rgba(255,255,255,.12); font-size:12px; font-weight:700; text-decoration:none; }
        .registration-back:hover { color:#fff; background:rgba(255,255,255,.2); }
        .registration-back:focus-visible { outline:3px solid #f8d978; outline-offset:3px; }
    </style>

</head>

<body class="business-registration-page">

<div class="container business-registration-card">

    <section class="registration-hero"><div><a class="registration-back" href="dashboard.php">Back to Dashboard</a><p class="eyebrow">APPLICANT SERVICES / STEP 1</p><h1>Register your business</h1><p>Create a verified business profile and save its location for your permit application.</p></div><span>01</span></section>

    <p class="registration-applicant">
        Applicant:
        <strong>
            <?= htmlspecialchars($_SESSION["full_name"]) ?>
        </strong>
    </p>

    <?php if ($message !== ""): ?>

        <p class="message">
            <?= htmlspecialchars($message) ?>
        </p>

    <?php endif; ?>


    <form method="POST" class="business-registration-form">

        <label>Business Name</label>

        <input
            type="text"
            name="business_name"
            required
        >


        <label>Owner Name</label>

        <input
            type="text"
            name="owner_name"
            value="<?= htmlspecialchars($_SESSION["full_name"]) ?>"
            required
        >


        <label>Business Type</label>

        <select name="business_type" required>

            <option value="">
                Select Business Type
            </option>

            <option value="Retail">
                Retail
            </option>

            <option value="Food and Restaurant">
                Food and Restaurant
            </option>

            <option value="Computer Services">
                Computer Services
            </option>

            <option value="Construction">
                Construction
            </option>

        </select>


        <label>Business Location</label>
        <input type="hidden" name="latitude" id="latitude" required>
        <input type="hidden" name="longitude" id="longitude" required>
        <button type="button" id="capture-location" class="location-button">Use my current location</button>
        <p id="location-status" aria-live="polite">Allow location access to fill the address. Coordinates are sent to OpenStreetMap for lookup; please verify the result.</p>

        <label>Business Address</label>

        <textarea
            name="business_address"
            required
        ></textarea>


        <label>Barangay</label>

        <input
            type="text"
            name="barangay"
            required
        >


        <label>Municipality / City</label>

        <input
            type="text"
            name="municipality"
            value="Isabela"
            required
        >


        <label>Contact Number</label>

        <input
            type="text"
            name="contact_number"
        >


        <label>Business Email</label>

        <input
            type="email"
            name="email"
        >


        <label>Capitalization</label>

        <input
            type="number"
            name="capitalization"
            min="0"
            step="0.01"
            value="0"
        >


        <label>Number of Employees</label>

        <input
            type="number"
            name="number_of_employees"
            min="0"
            value="0"
        >


        <button type="submit" class="register-business-submit">
            Save business profile
        </button>

    </form>


</div>

<script>
const locationButton = document.getElementById('capture-location');
const locationStatus = document.getElementById('location-status');
const addressInput = document.querySelector('[name="business_address"]');
const barangayInput = document.querySelector('[name="barangay"]');
const municipalityInput = document.querySelector('[name="municipality"]');
const locationOptions = { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 };

const fillAddressFromLocation = async (position) => {
    const { latitude, longitude, accuracy } = position.coords;
    document.getElementById('latitude').value = latitude.toFixed(7);
    document.getElementById('longitude').value = longitude.toFixed(7);
    const coordinateSummary = `${latitude.toFixed(7)}, ${longitude.toFixed(7)} (GPS accuracy ±${Math.round(accuracy)} m)`;
    locationStatus.textContent = `GPS position saved: ${coordinateSummary}. Looking up the street address and barangay...`;

    try {
        const response = await fetch(`reverse_geocode.php?lat=${encodeURIComponent(latitude)}&lon=${encodeURIComponent(longitude)}`, {
            headers: { Accept: 'application/json' }
        });
        const location = await response.json();
        if (!response.ok) throw new Error(location.error || 'Address lookup failed.');

        const parts = location.address || {};
        const barangay = parts.quarter || parts.barangay || parts.suburb || parts.village || parts.city_district || parts.neighbourhood || parts.hamlet || '';
        const municipality = parts.municipality || parts.town || parts.city || municipalityInput.value || 'Isabela';
        const street = [parts.house_number, parts.road || parts.pedestrian || parts.residential || parts.path].filter(Boolean).join(' ');

        addressInput.value = street || location.display_name || barangay || '';
        if (barangay) barangayInput.value = barangay;
        if (municipality) municipalityInput.value = municipality;

        locationStatus.textContent = barangay
            ? `GPS position saved: ${coordinateSummary}. Address filled from OpenStreetMap; please verify it before saving.`
            : `GPS position saved: ${coordinateSummary}. No barangay was found; please enter it and verify the address.`;
    } catch (error) {
        locationStatus.textContent = `GPS position saved: ${coordinateSummary}. Address lookup failed; please enter the address and barangay manually.`;
    } finally {
        locationButton.disabled = false;
        locationButton.textContent = 'Use my current location';
    }
};

locationButton?.addEventListener('click', () => {
    if (!navigator.geolocation) {
        locationStatus.textContent = 'This browser does not support location services.';
        return;
    }
    locationButton.disabled = true;
    locationStatus.textContent = 'Waiting for location permission...';
    navigator.geolocation.getCurrentPosition(
        fillAddressFromLocation,
        (error) => {
            locationStatus.textContent = error.code === error.PERMISSION_DENIED
                ? 'Location permission was not granted. Allow access and try again.'
                : 'Unable to determine your location. Check your device settings and try again.';
            locationButton.disabled = false;
        },
        locationOptions
    );
});
</script>
</body>

</html>
