<?php

session_start();

require_once "db.php";

/*
|--------------------------------------------------------------------------
| Check login
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Only applicants
|--------------------------------------------------------------------------
*/

if ($_SESSION["role"] !== "applicant") {
    die("Access denied.");
}

$user_id = $_SESSION["user_id"];

/*
|--------------------------------------------------------------------------
| Get businesses belonging to logged-in user
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        b.id,
        b.business_name,
        b.owner_name,
        b.business_type,
        b.business_address,
        b.barangay,
        b.municipality,
        b.contact_number,
        b.capitalization,
        b.number_of_employees,
        b.status,
        b.latitude,
        b.longitude,
        b.created_at,
        (SELECT COUNT(*) FROM permit_applications pa WHERE pa.business_id = b.id) AS application_count
    FROM businesses b
    WHERE b.user_id = ?
    ORDER BY b.id DESC
");

$stmt->bind_param("i", $user_id);

$stmt->execute();

$result = $stmt->get_result();
$businesses = $result->fetch_all(MYSQLI_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Businesses - BIZEASE</title>

        <link rel="stylesheet"
            href="style.css?v=20261108">
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

</head>

<body class="businesses-page">
<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>Isabela permit operations</small></span></a>
        <div class="topbar-user"><span class="status-dot"></span><?= htmlspecialchars($_SESSION["full_name"]) ?><a class="button button-ghost" href="dashboard.php">Back to Dashboard</a><a class="button button-ghost" href="logout.php">Log out</a></div>
    </header>
    <main class="dashboard-main legacy-main">
    <section class="hero-row"><div><p class="eyebrow">BUSINESS PORTFOLIO</p><h1>Places that power Isabela.</h1><p class="lede">Keep your registered locations, permit readiness, and municipal footprint in one living view.</p></div><a class="button button-primary" href="business_register.php">+ Register a business</a></section>
    <section class="workspace-grid businesses-workspace">
        <div class="panel map-panel"><div class="panel-heading"><div><p class="eyebrow">LOCATION OVERVIEW</p><h2>Your mapped businesses</h2></div><span class="live-label"><i></i> Live map</span></div><div id="business-map"></div></div>
        <div class="panel portfolio-panel" role="region" aria-label="Registered businesses" tabindex="0">

    <?php if (count($businesses) === 0): ?>

        <p>
            You have not registered a business yet.
        </p>

        <a class="action-link" href="business_register.php"><span>01</span><strong>Add your first location</strong><small>Put your business on the municipal map</small></a>

    <?php else: ?>

        <?php foreach ($businesses as $business): ?>

            <article class="business-card portfolio-card">

                <h3>
                    <?= htmlspecialchars($business["business_name"]) ?>
                </h3>

                <p>
                    <span class="card-kicker">BUSINESS TYPE</span>
                    <strong><?= htmlspecialchars($business["business_type"]) ?></strong>
                </p>

                <p>
                    <strong>Address:</strong>
                    <?= htmlspecialchars($business["business_address"]) ?>,
                    <?= htmlspecialchars($business["barangay"]) ?>,
                    <?= htmlspecialchars($business["municipality"]) ?>
                </p>

                <div class="card-meta"><span><?= htmlspecialchars($business["barangay"]) ?></span><span class="status-pill"><?= htmlspecialchars($business["status"]) ?></span></div>
                <div class="card-actions">
                    <a href="business_view.php?id=<?= $business["id"] ?>">View details</a>
                    <?php if ((int) $business["application_count"] === 0): ?>
                        <a href="apply_permit.php?business_id=<?= $business["id"] ?>">Apply for permit</a>
                    <?php endif; ?>
                </div>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>

    </div></section>
    </main>
</div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const businesses = <?= json_encode($businesses ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const map = L.map('business-map', { scrollWheelZoom: false }).setView([10.2028, 122.9886], 14);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
const markerIcon = L.divIcon({ className: 'map-marker', html: '<span></span>', iconSize: [22, 22], iconAnchor: [11, 11] });
const mapped = businesses.filter((business) => business.latitude && business.longitude);
mapped.forEach((business) => L.marker([Number(business.latitude), Number(business.longitude)], { icon: markerIcon }).addTo(map).bindPopup('<strong>' + business.business_name + '</strong><br>' + business.business_address));
if (mapped.length === 1) map.setView([Number(mapped[0].latitude), Number(mapped[0].longitude)], 16);
if (mapped.length > 1) map.fitBounds(mapped.map((business) => [Number(business.latitude), Number(business.longitude)]), { padding: [25, 25], maxZoom: 16 });
</script>

</body>

</html>

<?php

$stmt->close();

?>