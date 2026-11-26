<?php

session_start();

require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if ($_SESSION["role"] !== "inspector") {
    die("Access denied.");
}

$inspector_id = $_SESSION["user_id"];

$application_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;

$message = "";
$checklist_results = [];

$inspection_checklist = [
    "business_at_site" => "Business is operating at the registered location.",
    "mapped_location" => "The inspected premises match the business location recorded on the profile and GIS map.",
    "fire_safety_setup" => "Fire exits and required safety equipment are present and usable.",
    "sanitation" => "Premises meet applicable sanitation and cleanliness standards.",
    "signage_and_premises" => "Business identification and premises match the application.",
];

$inspection_document_checks = [
    "business_registration" => "signage_and_premises",
    "business_premises_photo" => "signage_and_premises",
    "barangay_clearance" => "signage_and_premises",
    "business_address" => "mapped_location",
    "fire_safety" => "fire_safety_setup",
    "previous_permit" => "business_at_site",
    "gross_sales" => "business_at_site",
];


/*
|--------------------------------------------------------------------------
| Get application
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("

    SELECT

        permit_applications.id,
        permit_applications.application_number,
        permit_applications.status,

        businesses.business_name,
        businesses.owner_name,
        businesses.business_type,
        businesses.business_address,
        businesses.barangay,
        businesses.municipality,
        businesses.latitude,
        businesses.longitude

    FROM permit_applications

    INNER JOIN businesses
        ON permit_applications.business_id = businesses.id

    WHERE permit_applications.id = ?

");

$stmt->bind_param(
    "i",
    $application_id
);

$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    die("Application not found.");
}

$application = $result->fetch_assoc();

if (!in_array($application["status"], ["for_inspection", "for_reinspection"], true)) {
    $_SESSION["inspection_error_message"] = "This application is not ready for inspection.";
    header("Location: inspector_applications.php");
    exit;
}

$latitude = is_numeric($application["latitude"]) ? (float) $application["latitude"] : null;
$longitude = is_numeric($application["longitude"]) ? (float) $application["longitude"] : null;
$has_mapped_location = $latitude !== null
    && $longitude !== null
    && is_finite($latitude)
    && is_finite($longitude)
    && $latitude >= -90
    && $latitude <= 90
    && $longitude >= -180
    && $longitude <= 180
    && ($latitude !== 0.0 || $longitude !== 0.0);

$stmt->close();

$document_stmt = $conn->prepare("
    SELECT id, requirement_key, document_label, original_name, mime_type, uploaded_at
    FROM application_documents
    WHERE application_id = ?
    ORDER BY document_label
");
$document_stmt->bind_param("i", $application_id);
$document_stmt->execute();
$application_documents = $document_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$document_stmt->close();
require_once __DIR__ . "/application_document_visibility.php";
$application_documents = array_values(array_filter(
    $application_documents,
    static fn (array $document): bool => !is_bir_registration_document($document)
));

$documents_by_inspection_check = array_fill_keys(array_keys($inspection_checklist), []);
foreach ($application_documents as $document) {
    $check_key = $inspection_document_checks[$document["requirement_key"]] ?? "business_at_site";
    $documents_by_inspection_check[$check_key][] = $document;
}


/*
|--------------------------------------------------------------------------
| Process inspection
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $checklist_results = $_POST["checklist"] ?? [];
    foreach ($inspection_checklist as $key => $label) {
        if (!in_array($checklist_results[$key] ?? "", ["passed", "needs_correction"], true)) {
            $message = "Select a result for every inspector standard.";
            break;
        }
    }

    $inspection_datetime = trim((string) ($_POST["inspection_date"] ?? ""));
    $date_value = substr($inspection_datetime, 0, 10);
    $compliance_status = (string) ($_POST["compliance_status"] ?? "");
    $valid_datetime = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $inspection_datetime)
        && checkdate((int) substr($date_value, 5, 2), (int) substr($date_value, 8, 2), (int) substr($date_value, 0, 4));

    if (!$valid_datetime || !in_array($compliance_status, ["passed", "failed", "for_reinspection"], true)) {
        $message = "Enter a valid inspection date and compliance result.";
    }

    $findings = trim((string) ($_POST["findings"] ?? ""));
    if ($findings === "") {
        $message = "Record inspection findings before submitting.";
    }

    if ($message === "") {
        $remarks = trim((string) ($_POST["remarks"] ?? ""));
        $all_passed = !in_array("needs_correction", $checklist_results, true);
        $inspection_passed = $all_passed && $compliance_status === "passed";
        $new_status = $inspection_passed ? "under_review" : "for_reinspection";

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("
                INSERT INTO inspections
                    (application_id, inspector_id, inspection_date, findings, compliance_status, remarks)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("iissss", $application_id, $inspector_id, $date_value, $findings, $compliance_status, $remarks);
            if (!$stmt->execute()) {
                throw new RuntimeException("Inspection could not be saved.");
            }
            $stmt->close();

            $check_stmt = $conn->prepare("
                INSERT INTO application_checklist_items
                    (application_id, reviewer_role, requirement_key, requirement_label, result, notes, reviewer_id)
                VALUES (?, 'inspector', ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    requirement_label = VALUES(requirement_label),
                    result = VALUES(result),
                    notes = VALUES(notes),
                    reviewer_id = VALUES(reviewer_id)
            ");
            foreach ($inspection_checklist as $key => $label) {
                $result_value = $checklist_results[$key];
                $notes = trim((string) ($_POST["checklist_notes"][$key] ?? ""));
                $check_stmt->bind_param("issssi", $application_id, $key, $label, $result_value, $notes, $inspector_id);
                if (!$check_stmt->execute()) {
                    throw new RuntimeException("Inspector checklist could not be saved.");
                }
            }
            $check_stmt->close();

            $update = $conn->prepare("UPDATE permit_applications SET status = ? WHERE id = ?");
            $update->bind_param("si", $new_status, $application_id);
            if (!$update->execute()) {
                throw new RuntimeException("Application status could not be updated.");
            }
            $update->close();
            $conn->commit();

            $_SESSION["inspection_success_message"] = $inspection_passed
                ? "Inspection passed. The application is ready for admin review."
                : "Inspection saved. Items needing correction are queued for reinspection.";
            header("Location: inspector_dashboard.php");
            exit;
        } catch (Throwable $error) {
            $conn->rollback();
            error_log("Inspection save failed: " . $error->getMessage());
            $message = "The inspection could not be saved. Please try again.";
        }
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
        Conduct Inspection - BIZEASE
    </title>

    <link rel="stylesheet"
          href="style.css?v=20260926">
    <link rel="stylesheet" href="assessor_green.css?v=20260925">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        body.inspector-form-page { min-height:100vh; padding:30px 16px 56px; background:linear-gradient(145deg,#eff6ea,#e8f2f5); }
        .inspector-form-page .container.review-layout { width:calc(100% - 32px); max-width:none; margin:0 auto; padding:0 0 24px; overflow:hidden; border:1px solid #d9e7cf; border-radius:18px; background:#f7faf5; box-shadow:0 14px 34px rgba(55,86,49,.12); }
        .inspector-form-page .review-layout > .back-link { display:inline-flex; align-items:center; min-height:40px; margin:0 0 20px; padding:0 13px; border:1px solid #d9e7cf; color:#435d2a; background:#edf4df; font-size:13px; font-weight:700; text-decoration:none; }
        .inspector-form-page .review-layout > .back-link:hover { border-color:#526d31; background:#e4efda; }
        .inspection-page-header { padding:22px 22px 20px; background:#526d31; }
        .inspector-form-page .inspection-page-header > .back-link { display:inline-flex; align-items:center; min-height:40px; margin:0 0 16px; padding:0 13px; border:1px solid rgba(255,255,255,.55); border-radius:8px; color:#fff; background:rgba(255,255,255,.12); font-size:13px; font-weight:700; text-decoration:none; }
        .inspector-form-page .inspection-page-header > .back-link:hover { border-color:#f2c75c; color:#111; background:#f2c75c; }
        .inspector-form-page .inspection-page-header > h1 { margin:0; padding:0 0 6px; color:#111; font-size:30px; font-weight:800; }
        .inspector-form-page .inspection-title-brand { color:#f2c75c; }
        .inspector-form-page .inspection-title-location { color:#111; font-weight:800; }
        .inspector-form-page .inspection-page-header > h2 { margin:0; padding:0; color:#111; font-size:17px; font-weight:800; }
        .inspector-form-page .review-layout > hr { display:none; }
        .inspector-form-page .review-layout > h3 { margin:18px 0 0; padding:15px 22px; border-top:1px solid #d9e7cf; color:#435d2a; background:#edf4df; }
        .inspector-form-page .review-layout > p:not(.message) { display:inline-block; width:calc(50% - 27px); min-height:82px; margin:12px 0 0 16px; padding:14px 15px; vertical-align:top; border:1px solid #d9e7cf; border-radius:12px; color:#43504a; background:#f0f7e9; font-size:13px; line-height:1.5; overflow-wrap:anywhere; }
        .inspector-form-page .review-layout > p strong { display:block; margin-bottom:5px; color:#435d2a; font-size:10px; letter-spacing:.08em; text-transform:uppercase; }
        .inspector-form-page .review-layout > p.message { margin:12px 22px; }
        .inspection-location { margin:24px 0; padding:20px; border:1px solid #d9e7cf; background:#f7faf5; }
        .inspection-location, .inspection-documents { margin-left:16px; margin-right:16px; border-radius:12px; box-shadow:0 5px 16px rgba(49,70,33,.05); }
        .inspection-location h3,.inspection-documents h3 { margin:0 0 8px; color:#2f4d22; }
        .inspection-location-copy { margin:0 0 14px; color:#607168; font-size:13px; line-height:1.55; }
        #inspection-location-map { height:360px; border:1px solid #cdddc2; background:#e8f0e6; z-index:0; }
        .inspection-location-coordinates { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px 16px; margin:12px 0 0; color:#52645b; font-size:12px; font-variant-numeric:tabular-nums; }
        .inspection-location-coordinates a,.inspection-documents a { color:#435d2a; font-weight:700; }
        .inspection-map-unavailable { padding:18px; border:1px dashed #c7d7bf; color:#607168; background:#fff; font-size:13px; }
        .inspection-live-location { display:grid; gap:9px; margin:0 0 14px; }
        .inspection-live-controls { display:flex; flex-wrap:wrap; gap:9px; }
        .inspection-live-controls button { min-height:42px; padding:0 14px; border-radius:7px; font-size:13px; }
        .inspection-live-controls .inspection-location-stop { border:1px solid #cdddc2; color:#435d2a; background:#fff; box-shadow:none; }
        .inspection-live-status { margin:0; color:#52645b; font-size:12px; line-height:1.5; }
        .inspection-map-legend { display:flex; flex-wrap:wrap; gap:12px 18px; margin:12px 0 0; color:#52645b; font-size:11px; }
        .inspection-map-legend span { display:inline-flex; align-items:center; gap:7px; }
        .inspection-map-legend i { width:10px; height:10px; border:2px solid #fff; border-radius:50%; background:#526d31; box-shadow:0 0 0 1px #526d31; }
        .inspection-map-legend .inspector-dot { background:#1479b8; box-shadow:0 0 0 1px #1479b8; }
        .inspection-documents { margin-top:18px; margin-bottom:22px; border:1px solid #d9e7cf; background:#fff; overflow:hidden; }
        .inspection-documents summary { padding:14px 16px; color:#435d2a; background:#edf4df; cursor:pointer; font-size:13px; font-weight:800; }
        .inspection-documents[open] summary { border-bottom:1px solid #d9e7cf; }
        .inspection-documents > p { color:#607168; font-size:13px; }
        .inspection-document-table-wrap { overflow-x:auto; background:#fff; }
        .inspection-document-table { width:100%; min-width:680px; border-collapse:collapse; text-align:left; }
        .inspection-document-table th { padding:12px 14px; color:#435d2a; border-bottom:1px solid #d9e7cf; background:#edf4df; font-size:11px; text-transform:uppercase; }
        .inspection-document-table td { padding:12px 14px; color:#43504a; border-bottom:1px solid #e8eee4; font-size:13px; vertical-align:middle; }
        .inspection-document-table tbody tr:last-child td { border-bottom:0; }
        .inspection-document-table .document-action { display:inline-flex; padding:7px 10px; border:1px solid #cdddc2; background:#f7faf5; white-space:nowrap; }
        .inspection-report-form { margin:0; padding:20px; background:#edf4df; }
        .inspection-report-form > h3 { margin:0 -20px 16px; padding:15px 22px; border-top:1px solid #d9e7cf; color:#435d2a; background:#f7faf5; }
        .inspection-checklist { display:grid; gap:12px; margin:16px 0 22px; }
        .inspection-check-item { display:grid; gap:10px; padding:16px; border:1px solid #d9e7cf; border-radius:12px; background:#f0f7e9; box-shadow:0 5px 14px rgba(49,70,33,.04); }
        .inspection-check-item > label { color:#435d2a; font-size:12px; font-weight:800; line-height:1.5; }
        .inspection-check-documents { display:grid; gap:6px; padding:10px 12px; border-left:3px solid #526d31; background:#edf4df; }
        .inspection-check-documents span { color:#607168; font-size:10px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; }
        .inspection-check-documents a { overflow-wrap:anywhere; color:#435d2a; font-size:12px; font-weight:700; }
        .inspection-check-item select, .inspection-check-item textarea, .inspection-report-form > input, .inspection-report-form > select, .inspection-report-form > textarea { width:100%; margin:0; padding:11px; border:1px solid #c7d7bf; border-radius:9px; background:#fff; color:#263a28; font:inherit; }
        .inspection-report-form > label { display:block; margin:16px 0 7px; color:#435d2a; font-size:10px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
        .inspection-report-form > button[type="submit"] { width:100%; margin-top:16px; padding:14px; border-radius:9px; color:#fff; background:#526d31; font-weight:700; }
        .inspection-report-form > button[type="submit"]:hover { background:#435d2a; }
        @media (max-width:620px) { body.inspector-form-page { padding:16px 10px 36px; } .inspector-form-page .container.review-layout { width:100%; } .inspection-page-header { padding:18px 16px; } .inspector-form-page .review-layout > p:not(.message) { display:block; width:auto; min-height:0; margin:10px 16px 0; } .inspection-location { padding:14px; } #inspection-location-map { height:290px; } .inspection-report-form { padding:16px; } .inspection-report-form > h3 { margin-left:-16px; margin-right:-16px; } }
    </style>

</head>

<body class="admin-review-page inspector-form-page">

<div class="container review-layout">
    <header class="inspection-page-header">
        <a class="back-link" href="inspector_applications.php">
            ← Back to Applications
        </a>
        <h1><span class="inspection-title-brand">BIZEASE</span><span class="inspection-title-location">_Isabela</span></h1>
        <h2>Business Inspection</h2>
    </header>

    <?php if ($message !== ""): ?>

        <p class="message">
            <?= htmlspecialchars($message) ?>
        </p>

    <?php endif; ?>

    <hr>

    <h3>
        <?= htmlspecialchars(
            $application["application_number"]
        ) ?>
    </h3>

    <p>

        <strong>Business:</strong><br>

        <?= htmlspecialchars(
            $application["business_name"]
        ) ?>

    </p>

    <p>

        <strong>Owner:</strong><br>

        <?= htmlspecialchars(
            $application["owner_name"]
        ) ?>

    </p>

    <p>

        <strong>Business Type:</strong><br>

        <?= htmlspecialchars(
            $application["business_type"]
        ) ?>

    </p>

    <p>

        <strong>Address:</strong><br>

        <?= htmlspecialchars(
            $application["business_address"]
        ) ?>,

        <?= htmlspecialchars(
            $application["barangay"]
        ) ?>,

        <?= htmlspecialchars(
            $application["municipality"]
        ) ?>

    </p>

    <section class="inspection-location" aria-labelledby="inspection-location-title">
        <h3 id="inspection-location-title">Business location</h3>
        <p class="inspection-location-copy">Compare the registered map pin with the premises you visit.</p>
        <?php if ($has_mapped_location): ?>
            <div class="inspection-live-location">
                <div class="inspection-live-controls">
                    <button type="button" id="start-inspector-location">Start live location</button>
                    <button type="button" id="stop-inspector-location" class="inspection-location-stop" hidden>Stop sharing location</button>
                </div>
                <p class="inspection-live-status" id="inspector-location-status" role="status" aria-live="polite">Live location is off. Start it when you arrive at the business. Your position stays on this device.</p>
            </div>
            <div id="inspection-location-map" role="application" aria-label="Map showing the registered business location"></div>
            <div class="inspection-map-legend" aria-label="Map legend">
                <span><i></i> Registered business</span>
                <span><i class="inspector-dot"></i> Inspector device and GPS accuracy area</span>
            </div>
            <p class="inspection-location-coordinates">
                <span>Coordinates: <?= number_format($latitude, 7, ".", "") ?>, <?= number_format($longitude, 7, ".", "") ?></span>
                <a href="https://www.openstreetmap.org/?mlat=<?= rawurlencode((string) $latitude) ?>&amp;mlon=<?= rawurlencode((string) $longitude) ?>#map=18/<?= rawurlencode((string) $latitude) ?>/<?= rawurlencode((string) $longitude) ?>" target="_blank" rel="noopener noreferrer">Open larger map</a>
            </p>
        <?php else: ?>
            <p class="inspection-map-unavailable">No valid map location has been saved for this business. Confirm the address with the applicant before the site visit.</p>
        <?php endif; ?>
    </section>

    <details class="inspection-documents">
        <summary>All applicant documents (<?= count($application_documents) ?>)</summary>
        <?php if ($application_documents === []): ?>
            <p>No documents were uploaded for this application.</p>
        <?php else: ?>
            <div class="inspection-document-table-wrap">
                <table class="inspection-document-table">
                    <thead>
                        <tr>
                            <th scope="col">Requirement</th>
                            <th scope="col">File name</th>
                            <th scope="col">Type</th>
                            <th scope="col">Uploaded</th>
                            <th scope="col">File</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($application_documents as $document): ?>
                            <tr>
                                <td><?= htmlspecialchars($document["document_label"]) ?></td>
                                <td><?= htmlspecialchars($document["original_name"]) ?></td>
                                <td><?= htmlspecialchars(strtoupper(str_replace("image/", "", str_replace("application/", "", $document["mime_type"])))) ?></td>
                                <td><?= htmlspecialchars($document["uploaded_at"]) ?></td>
                                <td><a class="document-action" href="download_application_document.php?id=<?= (int) $document["id"] ?>">Open / download</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </details>

    <hr>

    <h3>Inspection Report</h3>

    <form method="POST" class="inspection-report-form">

        <h3>Inspector standards</h3>
        <div class="inspection-checklist">
            <?php foreach ($inspection_checklist as $key => $label): ?>
                <div class="inspection-check-item">
                    <label for="check-<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($label) ?></label>
                    <?php if ($documents_by_inspection_check[$key] !== []): ?>
                        <div class="inspection-check-documents">
                            <span>Supporting applicant documents</span>
                            <?php foreach ($documents_by_inspection_check[$key] as $document): ?>
                                <a href="download_application_document.php?id=<?= (int) $document["id"] ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($document["document_label"]) ?> · <?= htmlspecialchars($document["original_name"]) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <select id="check-<?= htmlspecialchars($key) ?>" name="checklist[<?= htmlspecialchars($key) ?>]" required>
                        <option value="">Select result</option>
                        <option value="passed" <?= ($checklist_results[$key] ?? "") === "passed" ? "selected" : "" ?>>Passed</option>
                        <option value="needs_correction" <?= ($checklist_results[$key] ?? "") === "needs_correction" ? "selected" : "" ?>>Needs correction</option>
                    </select>
                    <textarea name="checklist_notes[<?= htmlspecialchars($key) ?>]" rows="2" placeholder="Optional notes for this check"></textarea>
                </div>
            <?php endforeach; ?>
        </div>

        <label>
            Inspection Date
        </label>

        <input
            type="datetime-local"
            name="inspection_date"
            required
        >

        <label>
            Compliance Result
        </label>

        <select
            name="compliance_status"
            required
        >

            <option value="">
                Select Result
            </option>

            <option value="passed">
                Passed
            </option>

            <option value="failed">
                Failed
            </option>

            <option value="for_reinspection">
                For Reinspection
            </option>

        </select>

        <label>
            Inspection Findings
        </label>

        <textarea
            name="findings"
            rows="6"
            required
        ></textarea>

        <label>
            Remarks
        </label>

        <textarea
            name="remarks"
            rows="5"
        ></textarea>

        <br>

        <button type="submit">
            Submit Inspection Report
        </button>

    </form>

</div>

<?php if ($has_mapped_location): ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const inspectionCoordinates = [<?= json_encode($latitude) ?>, <?= json_encode($longitude) ?>];
const inspectionMap = L.map('inspection-location-map', { scrollWheelZoom: false }).setView(inspectionCoordinates, 18);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors',
    maxZoom: 19,
}).addTo(inspectionMap);
L.circleMarker(inspectionCoordinates, {
    radius: 9,
    color: '#ffffff',
    weight: 3,
    fillColor: '#526d31',
    fillOpacity: 1,
}).addTo(inspectionMap).bindTooltip('Registered business');

const startLocationButton = document.getElementById('start-inspector-location');
const stopLocationButton = document.getElementById('stop-inspector-location');
const locationStatus = document.getElementById('inspector-location-status');
let locationWatchId = null;
let inspectorMarker = null;
let inspectorAccuracyCircle = null;
let inspectorDistanceLine = null;
let hasReceivedInspectorLocation = false;
const arrivalRadiusMeters = 50;

const removeInspectorLocation = () => {
    [inspectorMarker, inspectorAccuracyCircle, inspectorDistanceLine].forEach((layer) => {
        if (layer) inspectionMap.removeLayer(layer);
    });
    inspectorMarker = null;
    inspectorAccuracyCircle = null;
    inspectorDistanceLine = null;
    hasReceivedInspectorLocation = false;
};

const stopInspectorLocation = (statusMessage) => {
    if (locationWatchId !== null) {
        navigator.geolocation.clearWatch(locationWatchId);
        locationWatchId = null;
    }
    removeInspectorLocation();
    startLocationButton.hidden = false;
    stopLocationButton.hidden = true;
    if (statusMessage) locationStatus.textContent = statusMessage;
};

const distanceInMeters = (first, second) => {
    const radians = (degrees) => degrees * Math.PI / 180;
    const latitudeDifference = radians(second[0] - first[0]);
    const longitudeDifference = radians(second[1] - first[1]);
    const firstLatitude = radians(first[0]);
    const secondLatitude = radians(second[0]);
    const value = Math.sin(latitudeDifference / 2) ** 2
        + Math.cos(firstLatitude) * Math.cos(secondLatitude) * Math.sin(longitudeDifference / 2) ** 2;
    return 6371000 * 2 * Math.atan2(Math.sqrt(value), Math.sqrt(Math.max(0, 1 - value)));
};

const formatDistance = (distance) => distance < 1000
    ? `${Math.round(distance)} m`
    : `${(distance / 1000).toFixed(2)} km`;

const updateInspectorLocation = (position) => {
    const coordinates = [position.coords.latitude, position.coords.longitude];
    const accuracy = Math.max(0, position.coords.accuracy);
    const distance = distanceInMeters(inspectionCoordinates, coordinates);

    if (!inspectorMarker) {
        inspectorMarker = L.circleMarker(coordinates, {
            radius: 8,
            color: '#ffffff',
            weight: 3,
            fillColor: '#1479b8',
            fillOpacity: 1,
        }).addTo(inspectionMap);
        inspectorAccuracyCircle = L.circle(coordinates, {
            radius: accuracy,
            color: '#1479b8',
            weight: 1,
            fillColor: '#1479b8',
            fillOpacity: 0.12,
        }).addTo(inspectionMap);
        inspectorDistanceLine = L.polyline([inspectionCoordinates, coordinates], {
            color: '#1479b8',
            weight: 2,
            dashArray: '6 7',
        }).addTo(inspectionMap);
    } else {
        inspectorMarker.setLatLng(coordinates);
        inspectorAccuracyCircle.setLatLng(coordinates).setRadius(accuracy);
        inspectorDistanceLine.setLatLngs([inspectionCoordinates, coordinates]);
    }

    if (!hasReceivedInspectorLocation || !inspectionMap.getBounds().contains(coordinates)) {
        inspectionMap.fitBounds(L.latLngBounds([inspectionCoordinates, coordinates]), { padding: [28, 28], maxZoom: 18 });
        hasReceivedInspectorLocation = true;
    }

    const accuracyText = `GPS accuracy ±${Math.round(accuracy)} m`;
    if (accuracy > 50) {
        locationStatus.textContent = `${formatDistance(distance)} from the registered pin. ${accuracyText}; proximity cannot be confirmed yet.`;
    } else if (distance + accuracy <= arrivalRadiusMeters) {
        locationStatus.textContent = `Within ${arrivalRadiusMeters} m of the registered pin, accounting for reported GPS accuracy. ${accuracyText}.`;
    } else if (distance - accuracy <= arrivalRadiusMeters) {
        locationStatus.textContent = `Near the registered pin, but arrival within ${arrivalRadiusMeters} m cannot be confirmed. ${accuracyText}.`;
    } else {
        locationStatus.textContent = `${formatDistance(distance)} from the registered pin. ${accuracyText}.`;
    }
};

startLocationButton.addEventListener('click', () => {
    if (!('geolocation' in navigator)) {
        locationStatus.textContent = 'Live location is not supported by this browser.';
        return;
    }

    startLocationButton.hidden = true;
    stopLocationButton.hidden = false;
    locationStatus.textContent = 'Waiting for browser location permission and a GPS fix...';
    locationWatchId = navigator.geolocation.watchPosition(updateInspectorLocation, (error) => {
        const messages = {
            1: 'Location permission was denied. Allow location access in browser settings, then try again.',
            2: 'Your current location is unavailable. Check device location services and try again.',
            3: 'Finding your location timed out. Try again where GPS reception is clearer.',
        };
        stopInspectorLocation(messages[error.code] || 'Unable to read your current location. Try again.');
    }, {
        enableHighAccuracy: true,
        maximumAge: 5000,
        timeout: 20000,
    });
});

stopLocationButton.addEventListener('click', () => {
    stopInspectorLocation('Live location sharing stopped. The inspector marker has been removed from this map.');
});
window.addEventListener('pagehide', () => {
    if (locationWatchId !== null) navigator.geolocation.clearWatch(locationWatchId);
});
</script>
<?php endif; ?>

</body>

</html>
