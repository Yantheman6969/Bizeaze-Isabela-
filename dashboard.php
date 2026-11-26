<?php

session_start();

require_once "db.php";

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");
    exit;

}

if (in_array($_SESSION["role"], ["applicant", "user"], true)) {
    header("Location: applicant_dashboard.php");
    exit;
}

$location_query = $conn->query("SELECT b.business_name, COALESCE(NULLIF(b.address, ''), b.business_address) AS address, b.latitude, b.longitude, b.status AS business_status, latest_application.status AS application_status, CASE WHEN latest_application.status = 'needs_correction' OR (latest_application.status = 'for_reinspection' AND EXISTS (SELECT 1 FROM application_checklist_items aci WHERE aci.application_id = latest_application.id AND aci.reviewer_role = 'inspector' AND aci.result = 'needs_correction')) THEN 1 ELSE 0 END AS needs_correction FROM businesses b LEFT JOIN permit_applications latest_application ON latest_application.id = (SELECT MAX(pa.id) FROM permit_applications pa WHERE pa.business_id = b.id) WHERE b.latitude IS NOT NULL AND b.longitude IS NOT NULL AND b.latitude <> 0 AND b.longitude <> 0 ORDER BY b.business_name");
$locations = $location_query ? $location_query->fetch_all(MYSQLI_ASSOC) : [];
$stats_query = $conn->query("SELECT (SELECT COUNT(*) FROM businesses) AS businesses, (SELECT COUNT(*) FROM applications) AS applications, (SELECT COUNT(*) FROM applications WHERE status IN ('Approved', 'Released', 'Complete')) AS cleared");
$stats = $stats_query ? $stats_query->fetch_assoc() : ['businesses' => 0, 'applications' => 0, 'cleared' => 0];

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BIZEASE | Operations dashboard</title>
    <link rel="stylesheet" href="style.css?v=20260927">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        .admin-map-search { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:10px; margin:0 0 14px; }
        .admin-map-search input { width:100%; min-height:42px; padding:0 12px; border:1px solid #cbd9c0; border-radius:8px; color:#263a28; background:#fff; font:inherit; }
        .admin-map-search input:focus { border-color:#526d31; outline:3px solid rgba(82,109,49,.16); }
        .admin-map-search p { grid-column:1/-1; margin:0; color:#607168; font-size:12px; }
        .admin-map-search button { min-height:42px; padding:0 13px; border:1px solid #cbd9c0; border-radius:8px; color:#435d2a; background:#f0f7e9; cursor:pointer; font:700 12px Arial,sans-serif; }
        .admin-map-search button:hover { color:#fff; background:#526d31; }
        .admin-map-legend { margin:0 0 14px; border:1px solid #d7e1d1; border-radius:10px; background:#f7faf5; }
        .admin-map-legend[open] { max-height:150px; overflow-y:auto; }
        .admin-map-legend summary { position:sticky; top:0; z-index:1; padding:8px 12px; color:#263a28; background:#f7faf5; cursor:pointer; font-size:11px; font-weight:800; }
        .admin-map-legend summary::marker { color:#526d31; }
        .admin-map-legend-table { width:100%; border-collapse:collapse; background:#fff; text-align:left; }
        .admin-map-legend-table th, .admin-map-legend-table td { padding:5px 10px; border-top:1px solid #e4ebe0; color:#263a28; font-size:11px; }
        .admin-map-legend-table th { color:#526d31; background:#f0f7e9; font-size:10px; letter-spacing:.06em; text-transform:uppercase; }
        .admin-map-legend-table td:first-child { width:52px; }
        .admin-map-legend-table button { width:100%; padding:4px 6px; border:1px solid transparent; border-radius:6px; color:#263a28; background:transparent; cursor:pointer; font:700 11px Arial,sans-serif; text-align:left; }
        .admin-map-legend-table button:hover, .admin-map-legend-table button[aria-pressed="true"] { border-color:#526d31; background:#e8f1dd; }
        .admin-map-legend-swatch { display:inline-block; width:15px; height:15px; border:3px solid #fff; border-radius:50%; box-shadow:0 0 0 2px currentColor; vertical-align:middle; }
        .admin-map-legend-swatch.status-no-application { color:#334155; background:#475569; }
        .admin-map-legend-swatch.status-submitted { color:#1e40af; background:#1d4ed8; }
        .admin-map-legend-swatch.status-needs-correction { color:#9a3412; background:#ea580c; }
        .admin-map-legend-swatch.status-for-assessment { color:#5b21b6; background:#7c3aed; }
        .admin-map-legend-swatch.status-for-inspection { color:#115e59; background:#0f766e; }
        .admin-map-legend-swatch.status-for-reinspection { color:#86198f; background:#c026d3; }
        .admin-map-legend-swatch.status-under-review { color:#854d0e; background:#a16207; }
        .admin-map-legend-swatch.status-approved { color:#166534; background:#15803d; }
        .admin-map-legend-swatch.status-rejected { color:#991b1b; background:#b91c1c; }
        .map-marker.status-no-application { border-color:#334155; background:#475569; }
        .map-marker.status-submitted { border-color:#1e40af; background:#1d4ed8; }
        .map-marker.status-needs-correction { border-color:#9a3412; background:#ea580c; }
        .map-marker.status-for-assessment { border-color:#5b21b6; background:#7c3aed; }
        .map-marker.status-for-inspection { border-color:#115e59; background:#0f766e; }
        .map-marker.status-for-reinspection { border-color:#86198f; background:#c026d3; }
        .map-marker.status-under-review { border-color:#854d0e; background:#a16207; }
        .map-marker.status-approved { border-color:#166534; background:#15803d; }
        .map-marker.status-rejected { border-color:#991b1b; background:#b91c1c; }
        .map-marker-group { border-radius:50%; color:#fff; font:800 12px Arial,sans-serif; }
        .map-marker-group span { width:auto; height:auto; color:#fff; background:transparent; }
        .staff-workspace .map-panel { display:flex; min-height:0; flex-direction:column; gap:0; padding:20px; border:1px solid #dce7d2; border-radius:16px; background:#fff; box-shadow:0 12px 30px rgba(49,70,33,.08); }
        .staff-workspace .map-panel .panel-heading { flex:0 0 auto; padding:2px 2px 16px; }
        .staff-workspace .map-panel .panel-heading h2 { color:#263a28; }
        .staff-workspace .admin-map-search { grid-template-columns:minmax(0,1fr) auto; align-items:center; gap:8px 10px; margin:0 0 14px; padding:11px 12px; border:1px solid #e0e9da; border-radius:11px; background:#f7faf5; }
        .staff-workspace .admin-map-search input { min-width:0; border-color:#d6e1cf; background:#fff; }
        .staff-workspace .admin-map-search p { padding:2px 1px 0; }
        .staff-workspace #business-map { flex:0 0 auto; width:100%; height:420px; min-height:320px; border:1px solid #dce7d2; border-radius:12px; background:#e8f0e6; }
        @media(max-width:480px) { .admin-map-search { grid-template-columns:1fr; } .admin-map-search p { grid-column:auto; } }
        @media(max-width:760px) { .staff-workspace .map-panel { padding:15px; border-radius:14px; }.staff-workspace .map-panel .panel-heading { align-items:flex-start; gap:12px; padding:2px 1px 14px; }.staff-workspace #business-map { height:340px; min-height:280px; } }
    </style>

</head>

<body class="<?= $_SESSION["role"] === "applicant" ? "applicant-workspace" : "staff-workspace" ?>">

<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>Isabela permit operations</small></span></a>
        <div class="topbar-user"><span class="status-dot"></span><?= htmlspecialchars($_SESSION["full_name"]) ?><a class="button button-ghost" href="logout.php">Log out</a></div>
    </header>
    <main class="dashboard-main">
        <section class="hero-row">
            <div><p class="eyebrow">LIVE MUNICIPALITY VIEW</p><h1>Good day, <?= htmlspecialchars($_SESSION["full_name"]) ?>.</h1><p class="lede">Track businesses, permits, and application progress across Isabela from one clear workspace.</p></div>
            <div class="role-chip"><?= htmlspecialchars(ucfirst($_SESSION["role"])) ?> workspace</div>
        </section>
        <section class="metric-grid">
            <div class="metric-card"><span>Registered businesses</span><strong><?= (int) $stats["businesses"] ?></strong><small>Mapped in the municipality</small></div>
            <div class="metric-card"><span>Total applications</span><strong><?= (int) $stats["applications"] ?></strong><small>Across all processing stages</small></div>
            <div class="metric-card accent"><span>Cleared permits</span><strong><?= (int) $stats["cleared"] ?></strong><small>Approved, released, or complete</small></div>
        </section>
        <section class="workspace-grid">
            <div class="panel map-panel"><div class="panel-heading"><div><p class="eyebrow">GIS TRACKING</p><h2>Business locations</h2></div><span class="live-label"><i></i> Live map</span></div><?php if ($_SESSION["role"] === "admin"): ?><div class="admin-map-search"><input id="business-map-search" type="search" placeholder="Search business, address, or status" aria-label="Search businesses on the map"><button id="business-map-clear" type="button">Clear</button><p id="business-map-result-count" aria-live="polite"></p></div><details class="admin-map-legend"><summary>Map status filter</summary><table class="admin-map-legend-table" aria-label="Filter map by application status"><thead><tr><th scope="col">Pin</th><th scope="col">Select status to filter</th></tr></thead><tbody><tr><td><span class="admin-map-legend-swatch status-no-application"></span></td><td><button type="button" data-map-status="status-no-application" aria-pressed="false">No application</button></td></tr><tr><td><span class="admin-map-legend-swatch status-submitted"></span></td><td><button type="button" data-map-status="status-submitted" aria-pressed="false">Submitted</button></td></tr><tr><td><span class="admin-map-legend-swatch status-for-assessment"></span></td><td><button type="button" data-map-status="status-for-assessment" aria-pressed="false">For assessment</button></td></tr><tr><td><span class="admin-map-legend-swatch status-needs-correction"></span></td><td><button type="button" data-map-status="status-needs-correction" aria-pressed="false">Needs correction</button></td></tr><tr><td><span class="admin-map-legend-swatch status-for-inspection"></span></td><td><button type="button" data-map-status="status-for-inspection" aria-pressed="false">For inspection</button></td></tr><tr><td><span class="admin-map-legend-swatch status-for-reinspection"></span></td><td><button type="button" data-map-status="status-for-reinspection" aria-pressed="false">For reinspection</button></td></tr><tr><td><span class="admin-map-legend-swatch status-under-review"></span></td><td><button type="button" data-map-status="status-under-review" aria-pressed="false">Under review</button></td></tr><tr><td><span class="admin-map-legend-swatch status-approved"></span></td><td><button type="button" data-map-status="status-approved" aria-pressed="false">Approved</button></td></tr><tr><td><span class="admin-map-legend-swatch status-rejected"></span></td><td><button type="button" data-map-status="status-rejected" aria-pressed="false">Rejected</button></td></tr></tbody></table></details><?php endif; ?><div id="business-map"></div></div>
            <aside class="panel action-panel <?= $_SESSION["role"] === "applicant" ? "applicant-actions" : "" ?>"><p class="eyebrow"><?= $_SESSION["role"] === "applicant" ? "APPLICANT SERVICES" : "YOUR WORKSPACE" ?></p><h2><?= $_SESSION["role"] === "applicant" ? "Manage your business" : "Move work forward" ?></h2>
                <?php if ($_SESSION["role"] === "assessor"): ?>
                    <a class="action-link" href="assessor_applications.php"><span>01</span><strong>Assess applications</strong><small>Review fees and assessment notes</small></a>
                <?php elseif ($_SESSION["role"] === "inspector"): ?>
                    <a class="action-link" href="inspector_applications.php"><span>01</span><strong>Inspect businesses</strong><small>Open scheduled field inspections</small></a>
                <?php elseif ($_SESSION["role"] === "admin"): ?>
                    <a class="action-link" href="admin_applications.php"><span>01</span><strong>Review applications</strong><small>Monitor the permit pipeline</small></a>
                    <a class="action-link" href="admin_permits.php"><span>02</span><strong>Issued permits</strong><small>View and print approved permits</small></a>
                    <a class="action-link" href="admin_daily_reports.php"><span>03</span><strong>Daily staff reports</strong><small>Print assessor and inspection activity</small></a>
                <?php else: ?>
                    <a class="action-link applicant-button register-business" href="business_register.php"><span>+</span><strong>Register a business</strong><small>Start a new business registration</small></a>
                    <a class="action-link applicant-button my-businesses" href="my_businesses.php"><span>⌂</span><strong>My businesses</strong><small>View your saved business locations</small></a>
                    <a class="action-link applicant-button my-applications" href="my_applications.php"><span>✓</span><strong>Track applications</strong><small>Check permit progress and updates</small></a>
                <?php endif; ?>
            </aside>
        </section>
    </main>
</div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const locations = <?= json_encode($locations, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const map = L.map('business-map', { scrollWheelZoom: false }).setView([10.2028, 122.9886], 14);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
const locationMarkers = L.featureGroup().addTo(map);
const searchInput = document.getElementById('business-map-search');
const clearSearchButton = document.getElementById('business-map-clear');
const resultCount = document.getElementById('business-map-result-count');
const statusFilterOptions = document.querySelectorAll('[data-map-status]');
let selectedMapStatus = '';

function getMarkerStatus(location) {
    const applicationStatus = String(location.application_status || '').toLowerCase();
    if (Number(location.needs_correction) === 1) return 'status-needs-correction';
    if (applicationStatus === 'for_assessment') return 'status-for-assessment';
    if (applicationStatus === 'submitted') return 'status-submitted';
    if (applicationStatus === 'for_inspection') return 'status-for-inspection';
    if (applicationStatus === 'for_reinspection') return 'status-for-reinspection';
    if (applicationStatus === 'under_review') return 'status-under-review';
    if (applicationStatus === 'approved') return 'status-approved';
    if (applicationStatus === 'rejected') return 'status-rejected';
    return 'status-no-application';
}

function getMarkerStatusLabel(location) {
    const applicationStatus = String(location.application_status || '').toLowerCase();
    const needsCorrection = Number(location.needs_correction) === 1;
    if (needsCorrection) {
        return applicationStatus === 'for_reinspection'
            ? 'Needs correction · for reinspection'
            : 'Needs correction';
    }
    if (applicationStatus === 'for_assessment') return 'For assessment';
    if (applicationStatus === 'submitted') return 'Submitted';
    if (applicationStatus === 'for_inspection') return 'For inspection';
    if (applicationStatus === 'for_reinspection') return 'For reinspection';
    if (applicationStatus === 'under_review') return 'Under review';
    if (applicationStatus === 'approved') return 'Approved';
    if (applicationStatus === 'rejected') return 'Rejected';
    return applicationStatus ? applicationStatus.replaceAll('_', ' ') : 'No application';
}

function renderBusinessLocations(query = '') {
    const normalizedQuery = query.trim().toLowerCase();
    const matchingLocations = locations.filter((location) => {
        const status = String(location.application_status || '');
        const needsCorrection = Number(location.needs_correction) === 1;
        const statusLabel = needsCorrection && status === 'for_assessment'
            ? 'Needs correction'
            : status ? status.replaceAll('_', ' ') : 'No application';
        const searchableText = [location.business_name, location.address, statusLabel, needsCorrection ? 'needs correction' : '', location.business_status].join(' ').toLowerCase();
        return searchableText.includes(normalizedQuery)
            && (!selectedMapStatus || getMarkerStatus(location) === selectedMapStatus);
    });

    locationMarkers.clearLayers();
    const coordinates = [];
    const locationGroups = new Map();
    matchingLocations.forEach((location) => {
        const point = [Number(location.latitude), Number(location.longitude)];
        const coordinateKey = `${point[0].toFixed(5)},${point[1].toFixed(5)}`;
        if (!locationGroups.has(coordinateKey)) locationGroups.set(coordinateKey, []);
        locationGroups.get(coordinateKey).push(location);
    });

    locationGroups.forEach((group) => {
        const location = group[0];
        const point = [Number(location.latitude), Number(location.longitude)];
        coordinates.push(point);
        const popup = document.createElement('div');
        group.forEach((groupLocation) => {
            const business = document.createElement('div');
            const businessName = document.createElement('strong');
            businessName.textContent = groupLocation.business_name;
            const address = document.createElement('div');
            address.textContent = groupLocation.address || '';
            const status = document.createElement('div');
            status.textContent = `Status: ${getMarkerStatusLabel(groupLocation)}`;
            business.append(businessName, address, status);
            popup.append(business);
        });
        const isGroup = group.length > 1;
        const markerStatus = getMarkerStatus(location);
        const statusIcon = L.divIcon({
            className: `map-marker ${markerStatus}${isGroup ? ' map-marker-group' : ''}`,
            html: `<span>${isGroup ? group.length : ''}</span>`,
            iconSize: isGroup ? [30, 30] : [22, 22],
            iconAnchor: isGroup ? [15, 15] : [11, 11]
        });
        L.marker(point, { icon: statusIcon }).bindPopup(popup).addTo(locationMarkers);
    });

    if (coordinates.length === 1) map.setView(coordinates[0], 16);
    else if (coordinates.length > 1) map.fitBounds(coordinates, { padding: [25, 25], maxZoom: 16 });
    else map.setView([10.2028, 122.9886], 14);

    if (resultCount) {
        resultCount.textContent = `${matchingLocations.length} of ${locations.length} mapped businesses`;
    }
}

searchInput?.addEventListener('input', () => renderBusinessLocations(searchInput.value));
statusFilterOptions.forEach((option) => {
    option.addEventListener('click', () => {
        const status = option.dataset.mapStatus || '';
        selectedMapStatus = selectedMapStatus === status ? '' : status;
        statusFilterOptions.forEach((filterOption) => {
            filterOption.setAttribute('aria-pressed', String(filterOption.dataset.mapStatus === selectedMapStatus));
        });
        renderBusinessLocations(searchInput?.value || '');
    });
});
clearSearchButton?.addEventListener('click', () => {
    searchInput.value = '';
    selectedMapStatus = '';
    statusFilterOptions.forEach((option) => option.setAttribute('aria-pressed', 'false'));
    renderBusinessLocations();
    searchInput.focus();
});
renderBusinessLocations();
</script>

</body>

</html>
