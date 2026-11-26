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


$user_id = (int) $_SESSION["user_id"];
$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));


/*
|--------------------------------------------------------------------------
| Get application ID
|--------------------------------------------------------------------------
*/

$application_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;


/*
|--------------------------------------------------------------------------
| Get application
|--------------------------------------------------------------------------
| The query below limits access to the applicant, admin, or assigned assessor.
*/

$stmt = $conn->prepare("
    SELECT

        permit_applications.id,
        permit_applications.application_number,
        permit_applications.application_type,
        permit_applications.application_date,
        permit_applications.status,
        permit_applications.remarks,
        permit_applications.updated_at,

        businesses.business_name,
        businesses.owner_name,
        businesses.business_type,
        businesses.business_address,
        businesses.barangay,
        businesses.municipality,
        (SELECT bp.id FROM business_permits bp WHERE bp.application_id = permit_applications.id ORDER BY bp.id DESC LIMIT 1) AS business_permit_id,
        (SELECT bp.permit_number FROM business_permits bp WHERE bp.application_id = permit_applications.id ORDER BY bp.id DESC LIMIT 1) AS business_permit_number,
        (SELECT bp.status FROM business_permits bp WHERE bp.application_id = permit_applications.id ORDER BY bp.id DESC LIMIT 1) AS business_permit_status

    FROM permit_applications

    INNER JOIN businesses
        ON permit_applications.business_id = businesses.id

    WHERE permit_applications.id = ?
    AND (
        businesses.user_id = ?
        OR ? = 'admin'
        OR EXISTS (
            SELECT 1
            FROM assessments assessor_record
            WHERE assessor_record.application_id = permit_applications.id
              AND assessor_record.assessor_id = ?
              AND ? = 'assessor'
        )
    )
");

$stmt->bind_param(
    "iisis",
    $application_id,
    $user_id,
    $role,
    $user_id,
    $role
);

$stmt->execute();

$result = $stmt->get_result();


if ($result->num_rows !== 1) {

    die("Application not found or access denied.");

}


$application = $result->fetch_assoc();

$stmt->close();

$document_requirements = require __DIR__ . "/permit_requirements.php";
require_once __DIR__ . "/application_document_visibility.php";
$application_type_key = strtolower(trim((string) $application["application_type"]));
$required_documents = $document_requirements[$application_type_key] ?? [];
$document_stmt = $conn->prepare("
    SELECT id, requirement_key, document_label, original_name, stored_name, mime_type, uploaded_at
    FROM application_documents
    WHERE application_id = ?
    ORDER BY document_label
");
$document_stmt->bind_param("i", $application_id);
$document_stmt->execute();
$application_documents = $document_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$document_stmt->close();
$application_documents = array_values(array_filter(
    $application_documents,
    static fn (array $document): bool => !is_bir_registration_document($document)
));

$assessment_stmt = $conn->prepare("
    SELECT permit_fee, business_tax, other_fees, total_amount, created_at
    FROM assessments
    WHERE application_id = ?
    ORDER BY id DESC
    LIMIT 1
");
$assessment_stmt->bind_param("i", $application_id);
$assessment_stmt->execute();
$assessment = $assessment_stmt->get_result()->fetch_assoc();
$assessment_stmt->close();

$review_checklist = [];
if (in_array($role, ["admin", "applicant", "user"], true)) {
    $checklist_stmt = $conn->prepare("
        SELECT reviewer_role, requirement_key, requirement_label, result, notes, reviewer_id, reviewed_at
        FROM application_checklist_items
        WHERE application_id = ?
        ORDER BY reviewer_role, requirement_key
    ");
    $checklist_stmt->bind_param("i", $application_id);
    $checklist_stmt->execute();
    $review_checklist = $checklist_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $checklist_stmt->close();
}

$application_status = strtolower((string) $application["status"]);
$application_success_message = (string) ($_SESSION["application_correction_success_message"] ?? "");
unset($_SESSION["application_correction_success_message"]);
$application_error_message = "";
$assessor_correction_documents = [
    "business_registration" => ["business_registration", "previous_permit"],
    "applicant_identity" => ["valid_id"],
    "barangay_clearance" => ["barangay_clearance"],
    "address_and_zoning" => ["business_address", "business_premises_photo"],
    "fire_safety_documents" => ["fire_safety"],
    "fee_assessment" => ["gross_sales"],
];
$correction_document_keys = [];
foreach ($review_checklist as $item) {
    if ($item["reviewer_role"] === "assessor" && $item["result"] === "needs_correction") {
        foreach ($assessor_correction_documents[$item["requirement_key"]] ?? [] as $requirement_key) {
            if (array_key_exists($requirement_key, $required_documents)) {
                $correction_document_keys[$requirement_key] = true;
            }
        }
    }
}

$is_applicant = in_array($role, ["applicant", "user"], true);
$can_replace_documents = $is_applicant
    && $application_status === "needs_correction"
    && $correction_document_keys !== [];

$_SESSION["application_correction_csrf"] ??= bin2hex(random_bytes(32));
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST" && isset($_POST["replace_corrected_documents"])) {
    if (!$can_replace_documents) {
        http_response_code(403);
        exit("Document replacement is not available for this application.");
    }

    $csrf_token = (string) ($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["application_correction_csrf"], $csrf_token)) {
        http_response_code(400);
        exit("Your session expired. Refresh the page and try again.");
    }

    $allowed_mime_types = [
        "application/pdf" => "pdf",
        "image/jpeg" => "jpg",
        "image/png" => "png",
    ];
    $max_file_size = 10 * 1024 * 1024;
    $uploaded_documents = [];
    $upload_errors = [];
    $file_info = finfo_open(FILEINFO_MIME_TYPE);
    if ($file_info === false) {
        $application_error_message = "File validation is unavailable. Please contact the permit office.";
    } else {
        foreach (array_keys($correction_document_keys) as $requirement_key) {
            $upload_error = (int) ($_FILES["documents"]["error"][$requirement_key] ?? UPLOAD_ERR_NO_FILE);
            if ($upload_error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($upload_error !== UPLOAD_ERR_OK) {
                $upload_errors[] = $required_documents[$requirement_key];
                continue;
            }

            $temporary_path = (string) ($_FILES["documents"]["tmp_name"][$requirement_key] ?? "");
            $file_size = (int) ($_FILES["documents"]["size"][$requirement_key] ?? 0);
            $mime_type = $temporary_path !== "" && is_uploaded_file($temporary_path)
                ? finfo_file($file_info, $temporary_path)
                : false;
            $is_business_photo = $requirement_key === "business_premises_photo";
            if (
                $file_size <= 0
                || $file_size > $max_file_size
                || !is_string($mime_type)
                || !isset($allowed_mime_types[$mime_type])
                || ($is_business_photo && !in_array($mime_type, ["image/jpeg", "image/png"], true))
            ) {
                $upload_errors[] = $required_documents[$requirement_key] . ($is_business_photo ? " (JPG or PNG up to 10 MB)" : " (PDF, JPG, or PNG up to 10 MB)");
                continue;
            }

            $uploaded_documents[$requirement_key] = [
                "temporary_path" => $temporary_path,
                "original_name" => basename(str_replace("\\", "/", (string) ($_FILES["documents"]["name"][$requirement_key] ?? ""))),
                "mime_type" => $mime_type,
                "stored_name" => bin2hex(random_bytes(24)) . "." . $allowed_mime_types[$mime_type],
            ];
        }
        finfo_close($file_info);
    }

    if ($application_error_message === "" && $upload_errors !== []) {
        $application_error_message = "Choose valid replacement files: " . implode(", ", $upload_errors) . ".";
    } elseif ($application_error_message === "" && $uploaded_documents === []) {
        $application_error_message = "Select at least one corrected file to upload.";
    } elseif ($application_error_message === "") {
        $upload_directory = __DIR__ . DIRECTORY_SEPARATOR . "private_uploads";
        $moved_files = [];
        $replaced_file_names = [];
        $conn->begin_transaction();
        try {
            if (!is_dir($upload_directory) && !mkdir($upload_directory, 0700, true) && !is_dir($upload_directory)) {
                throw new RuntimeException("Application upload folder is unavailable.");
            }

            foreach ($uploaded_documents as $requirement_key => $document) {
                $destination = $upload_directory . DIRECTORY_SEPARATOR . $document["stored_name"];
                if (!move_uploaded_file($document["temporary_path"], $destination)) {
                    throw new RuntimeException("A corrected application document could not be stored.");
                }
                $moved_files[] = $destination;

                $old_document = null;
                foreach ($application_documents as $existing_document) {
                    if ($existing_document["requirement_key"] === $requirement_key) {
                        $old_document = $existing_document;
                        break;
                    }
                }

                if ($old_document !== null) {
                    $replace_stmt = $conn->prepare("
                        UPDATE application_documents
                        SET document_label = ?, original_name = ?, stored_name = ?, mime_type = ?, uploaded_at = CURRENT_TIMESTAMP
                        WHERE id = ? AND application_id = ? AND requirement_key = ?
                    ");
                    $document_label = $required_documents[$requirement_key];
                    $document_id = (int) $old_document["id"];
                    $replace_stmt->bind_param("ssssiis", $document_label, $document["original_name"], $document["stored_name"], $document["mime_type"], $document_id, $application_id, $requirement_key);
                    if (!$replace_stmt->execute() || $replace_stmt->affected_rows !== 1) {
                        throw new RuntimeException("A corrected application document record could not be updated.");
                    }
                    $replace_stmt->close();
                    $replaced_file_names[] = basename((string) $old_document["stored_name"]);
                } else {
                    $insert_stmt = $conn->prepare("
                        INSERT INTO application_documents
                            (application_id, requirement_key, document_label, original_name, stored_name, mime_type)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $document_label = $required_documents[$requirement_key];
                    $insert_stmt->bind_param("isssss", $application_id, $requirement_key, $document_label, $document["original_name"], $document["stored_name"], $document["mime_type"]);
                    if (!$insert_stmt->execute()) {
                        throw new RuntimeException("A corrected application document record could not be saved.");
                    }
                    $insert_stmt->close();
                }
            }

            $status_stmt = $conn->prepare("
                UPDATE permit_applications pa
                INNER JOIN businesses b ON b.id = pa.business_id
                SET pa.status = 'submitted'
                WHERE pa.id = ? AND b.user_id = ? AND pa.status = 'needs_correction'
            ");
            $status_stmt->bind_param("ii", $application_id, $user_id);
            if (!$status_stmt->execute() || $status_stmt->affected_rows !== 1) {
                throw new RuntimeException("Application status changed before the corrected documents could be submitted.");
            }
            $status_stmt->close();
            $conn->commit();

            foreach ($replaced_file_names as $old_file_name) {
                $old_file_path = $upload_directory . DIRECTORY_SEPARATOR . $old_file_name;
                if (is_file($old_file_path) && !unlink($old_file_path)) {
                    error_log("Could not remove replaced application document: " . $old_file_path);
                }
            }

            $_SESSION["application_correction_success_message"] = "Corrected documents submitted. Your application has been returned to the assessor for review.";
            header("Location: application_view.php?id=" . $application_id);
            exit;
        } catch (Throwable $error) {
            $conn->rollback();
            foreach ($moved_files as $moved_file) {
                if (is_file($moved_file) && !unlink($moved_file)) {
                    error_log("Could not remove incomplete replacement upload: " . $moved_file);
                }
            }
            error_log("Corrected application document upload failed: " . $error->getMessage());
            $application_error_message = "The corrected documents could not be submitted. Please try again.";
        }
    }
}

$has_needs_correction = $application_status === "needs_correction"
    || ($application_status === "for_reinspection"
        && count(array_filter($review_checklist, static fn($item) => $item["reviewer_role"] === "inspector" && $item["result"] === "needs_correction")) > 0);
$application_status_label = strtoupper(str_replace("_", " ", $application_status));
$application_stages = [
    "submitted" => "Submitted",
    "for_assessment" => "For Assessment",
    "needs_correction" => "Needs Correction",
    "for_inspection" => "For Inspection",
    "for_reinspection" => "For Reinspection",
    "under_review" => "Under Review",
    "approved" => "Approved",
    "ready_for_pickup" => "Ready for Pickup",
];
$current_stage_index = array_search($application_status, array_keys($application_stages), true);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Application Details - BIZEASE</title>

    <link rel="stylesheet"
          href="style.css">
    <style>
        body.application-detail-page { min-height:100vh; padding:30px 16px 56px; background:linear-gradient(145deg,#eff6ea,#f6f8f2 55%,#e9f1e4); }
        .application-detail-shell { width:min(100%,1600px); margin:0 auto; padding:0 30px 28px; overflow:hidden; border:1px solid #d9e4d1; border-radius:16px; background:#fff; box-shadow:0 16px 38px rgba(49,70,33,.1); }
        .application-detail-header { margin:0 -30px 0; padding:28px 30px 24px; color:#fff; background:linear-gradient(125deg,#354f26,#526d31); }
        .application-detail-header .application-back-link { margin-bottom:18px; border-color:rgba(255,255,255,.55); color:#fff; background:rgba(255,255,255,.12); }
        .application-detail-header .application-back-link:hover { color:#263a28; background:#f8d978; }
        .application-detail-header .eyebrow { margin:0 0 9px; color:#dfeacb; }
        .application-detail-header h1 { margin:0; color:#fff; font-size:27px; }
        .application-detail-header p { margin:10px 0 0; color:#edf4df; font-size:13px; }
        .application-number { display:inline-block; margin-top:18px; padding:8px 11px; border:1px solid rgba(255,255,255,.28); border-radius:7px; color:#fff; background:rgba(255,255,255,.1); font:700 13px 'DM Sans',sans-serif; }
        .application-status-badge { display:inline-flex; align-items:center; margin:0 0 0 9px; padding:8px 11px; border-radius:20px; color:#40542b; background:#f8d978; font-size:10px; font-weight:800; letter-spacing:.04em; vertical-align:middle; }
        .application-status-badge.needs-correction { color:#74480c; background:#ffedc7; }
        .application-status-badge.for-reinspection { color:#07564f; background:#e3f2ed; }
        .application-status-badge.ready-for-pickup { color:#14432d; background:#dff7ea; }
        .application-correction-notice { margin:18px 0 0; padding:14px 16px; border:1px solid #edc780; border-left:4px solid #ba7118; color:#604312; background:#fff7e7; font-size:13px; line-height:1.55; }
        .application-correction-notice a { color:#74480c; font-weight:800; }
        .application-correction-notice.is-prominent { padding:18px 20px; border:2px solid #d99427; border-left:7px solid #ba7118; border-radius:10px; box-shadow:0 6px 18px rgba(116,72,12,.12); font-size:14px; }
        .application-correction-notice.is-prominent strong { display:block; margin-bottom:6px; font-size:16px; }
        .application-correction-edit { margin:20px 0 0; padding:20px; border:2px solid #e5bd6b; border-radius:12px; background:#fffaf0; }
        .application-correction-edit h2 { margin:0 0 8px; color:#74480c; font-size:18px; }
        .application-correction-edit > p { margin:0 0 14px; color:#604312; font-size:13px; line-height:1.55; }
        .correction-upload-list { display:grid; gap:10px; margin:14px 0; }
        .correction-upload-item { display:grid; gap:7px; padding:12px; border:1px solid #ead8b1; border-radius:8px; background:#fff; }
        .correction-upload-item label { color:#35452c; font-size:12px; font-weight:800; }
        .correction-upload-item a { color:#435d2a; font-size:12px; font-weight:700; overflow-wrap:anywhere; }
        .correction-upload-item input { width:100%; margin:0; padding:10px; border:1px solid #cbd9c0; border-radius:8px; background:#fff; font:inherit; }
        .correction-submit { min-height:44px; padding:0 16px; border:0; border-radius:8px; color:#fff; background:#8a5411; cursor:pointer; font:700 13px 'DM Sans',sans-serif; }
        .correction-submit:hover { background:#70430c; }
        .correction-upload-message { margin:14px 0; padding:12px 14px; border-radius:8px; color:#31532b; background:#e8f3df; font-size:13px; font-weight:700; }
        .correction-upload-message.is-error { color:#7a291c; background:#fff0ec; }
        .issued-permit-number { display:flex; align-items:center; justify-content:space-between; gap:16px; margin:22px 0 0; padding:14px 16px; border:1px solid #cbdcbd; border-radius:9px; background:#f3f8ed; }
        .issued-permit-number strong { color:#354f26; }
        .issued-permit-number a,.fee-receipt-link,.application-back-link { display:inline-flex; align-items:center; justify-content:center; min-height:40px; padding:0 13px; border:1px solid #526d31; border-radius:7px; color:#fff; background:#526d31; font-size:12px; font-weight:700; text-decoration:none; white-space:nowrap; }
        .issued-permit-number a:hover,.fee-receipt-link:hover,.application-back-link:hover { color:#fff; background:#435d2a; }
        .application-detail-section { padding:24px 0; border-bottom:1px solid #e3ebdd; }
        .application-detail-section h2 { margin:0 0 15px; color:#354f26; font-size:18px; }
        .application-facts { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:0 24px; }
        .application-fact { margin:0; padding:13px 0; border-bottom:1px solid #edf1e9; }
        .application-fact dt { margin-bottom:5px; color:#718078; font-size:10px; font-weight:800; letter-spacing:.07em; text-transform:uppercase; }
        .application-fact dd { margin:0; color:#29392b; font-size:13px; line-height:1.5; overflow-wrap:anywhere; }
        .application-documents { display:grid; gap:8px; margin:0; padding:0; list-style:none; }
        .application-documents li { display:flex; align-items:center; justify-content:space-between; gap:14px; padding:12px 14px; border:1px solid #e1e9db; border-radius:8px; background:#fafcf8; }
        .application-documents span { color:#35452c; font-size:12px; font-weight:700; }
        .application-documents a { color:#435d2a; font-size:12px; font-weight:700; overflow-wrap:anywhere; }
        .application-documents small { display:block; margin-top:4px; color:#748078; font-size:10px; font-weight:400; }
        .fee-assessment { margin:0; padding:18px; border:1px solid #d9e7cf; border-radius:10px; background:#f7faf5; }
        .fee-assessment h2 { margin:0 0 12px; color:#354f26; font-size:18px; }
        .fee-assessment table { width:100%; border-collapse:collapse; }
        .fee-assessment th,.fee-assessment td { padding:11px 10px; border-bottom:1px solid #dfe8d8; text-align:left; font-size:13px; }
        .fee-assessment th { color:#52645b; font-weight:600; }
        .fee-assessment th:last-child,.fee-assessment td:last-child { text-align:right; white-space:nowrap; }
        .fee-assessment .fee-total th,.fee-assessment .fee-total td { border-top:2px solid #526d31; border-bottom:0; color:#263a28; font-size:15px; font-weight:800; }
        .fee-assessment-note { margin:12px 0 0; color:#718078; font-size:11px; line-height:1.5; }
        .fee-receipt-link { margin-top:13px; }
        .application-progress { display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); gap:0; margin:0; padding:0; list-style:none; }
        .application-progress li { position:relative; padding:22px 8px 0 0; color:#879187; font-size:11px; line-height:1.4; }
        .application-progress li::before { position:absolute; top:0; left:0; width:10px; height:10px; border:2px solid #cfd9c8; border-radius:50%; background:#fff; content:""; }
        .application-progress li::after { position:absolute; top:5px; left:14px; right:10px; height:1px; background:#dce5d6; content:""; }
        .application-progress li:last-child::after { display:none; }
        .application-progress li.is-current { color:#435d2a; font-weight:800; }
        .application-progress li.is-current::before { border-color:#526d31; background:#526d31; box-shadow:0 0 0 4px #e7efde; }
        .application-progress li.is-complete { color:#526d31; }
        .application-remarks { margin:0; padding:13px 15px; border-left:3px solid #d5a83c; color:#52645b; background:#fff9e9; font-size:13px; line-height:1.6; }
        .application-checklists { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; }
        .application-checklists h3 { margin:0 0 9px; color:#435d2a; font-size:14px; }
        .application-checklists ul { margin:0; padding-left:18px; color:#52645b; font-size:12px; line-height:1.7; }
        @media(max-width:1000px) { .application-facts { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media(max-width:640px) { body.application-detail-page { padding:12px 10px 30px; }.application-detail-shell { padding:0 18px 22px; border-radius:12px; }.application-detail-header { margin-inline:-18px; padding:24px 18px 21px; }.application-detail-header h1 { font-size:23px; }.application-facts,.application-checklists { grid-template-columns:1fr; }.issued-permit-number { align-items:flex-start; flex-direction:column; }.application-progress { grid-template-columns:1fr; gap:10px; padding-left:5px; }.application-progress li { min-height:24px; padding:0 0 0 22px; }.application-progress li::before { top:1px; }.application-progress li::after { top:14px; bottom:-10px; left:5px; right:auto; width:1px; height:auto; }.application-progress li:last-child::after { display:none; }.application-documents li { align-items:flex-start; flex-direction:column; } }
        @media print { body.application-detail-page { padding:0; background:#fff; }.application-detail-shell { width:100%; padding:0 18px; border:0; border-radius:0; box-shadow:none; }.application-detail-header { print-color-adjust:exact; -webkit-print-color-adjust:exact; }.application-detail-footer { display:none; } }
    </style>

</head>

<body class="application-detail-page">
<main class="application-detail-shell">
    <header class="application-detail-header">
        <?php if ($role === "assessor"): ?>
            <a class="application-back-link" href="assessor_applications.php">Back to Applications</a>
        <?php elseif ($role === "admin"): ?>
            <a class="application-back-link" href="admin_applications.php">Back to Applications</a>
        <?php else: ?>
            <a class="application-back-link" href="my_applications.php">Back to My Applications</a>
        <?php endif; ?>
        <p class="eyebrow">BIZEASE ISABELA / PERMIT TRACKING</p>
        <h1>Permit Application</h1>
        <p><?= htmlspecialchars($application["business_name"]) ?> · <?= htmlspecialchars(ucfirst($application["application_type"])) ?> application</p>
        <span class="application-number"><?= htmlspecialchars(!empty($application["business_permit_number"]) ? $application["business_permit_number"] : $application["application_number"]) ?></span>
        <?php
            $detail_status_class = "";
            if ($application_status === "for_reinspection") { $detail_status_class = " for-reinspection"; }
            if ($application_status === "needs_correction") { $detail_status_class = " needs-correction"; }
            $permit_status_value = strtolower((string) ($application["business_permit_status"] ?? ""));
            if (!empty($permit_status_value) && $permit_status_value === "ready_for_pickup") {
                $detail_status_class = " ready-for-pickup";
                $application_status_label = "READY FOR PICKUP";
            }
        ?>
        <span class="application-status-badge<?= htmlspecialchars($detail_status_class) ?>"><?= htmlspecialchars($application_status_label) ?></span>
        <?php if ($has_needs_correction && $application_status !== "needs_correction"): ?>
            <span class="application-status-badge needs-correction">NEEDS CORRECTION</span>
        <?php endif; ?>
    </header>

    <?php if ($application_status === "needs_correction" && $is_applicant): ?>
        <div class="application-correction-notice is-prominent" role="alert"><strong>Action required: correct your application documents.</strong>Your application is on hold and will not move forward until you replace the requested file(s). Read the assessor feedback, upload corrected documents below, then submit them for review. <a href="#review-standards-title">View assessor feedback</a> · <a href="#replace-corrected-documents">Upload corrected documents</a></div>
    <?php elseif ($has_needs_correction && $is_applicant): ?>
        <div class="application-correction-notice" role="alert"><strong>Action needed:</strong> Review the inspector findings and notes below, then follow the instructions for the requested reinspection. <a href="#review-standards-title">View feedback</a></div>
    <?php endif; ?>
    <?php if ($application_success_message !== ""): ?>
        <p class="correction-upload-message" role="status"><?= htmlspecialchars($application_success_message) ?></p>
    <?php endif; ?>
    <?php if ($application_error_message !== ""): ?>
        <p class="correction-upload-message is-error" role="alert"><?= htmlspecialchars($application_error_message) ?></p>
    <?php endif; ?>

    <?php if (!empty($application["business_permit_number"])): ?>
        <section class="issued-permit-number" aria-label="Issued business permit">
            <div><strong>Business permit issued</strong><br><span><?= htmlspecialchars($application["business_permit_number"]) ?></span></div>
            <a href="print_permit.php?id=<?= (int) $application["business_permit_id"] ?>">View / Print Permit</a>
        </section>
    <?php endif; ?>

    <section class="application-detail-section" aria-labelledby="business-info-title">
        <h2 id="business-info-title">Business Information</h2>
        <dl class="application-facts">
            <div class="application-fact"><dt>Business name</dt><dd><?= htmlspecialchars($application["business_name"]) ?></dd></div>
            <div class="application-fact"><dt>Owner</dt><dd><?= htmlspecialchars($application["owner_name"]) ?></dd></div>
            <div class="application-fact"><dt>Business type</dt><dd><?= htmlspecialchars($application["business_type"]) ?></dd></div>
            <div class="application-fact"><dt>Business address</dt><dd><?= htmlspecialchars(implode(", ", array_filter([$application["business_address"], $application["barangay"], $application["municipality"]]))) ?></dd></div>
        </dl>
    </section>

    <section class="application-detail-section" aria-labelledby="application-info-title">
        <h2 id="application-info-title">Application Information</h2>
        <dl class="application-facts">
            <div class="application-fact"><dt><?= !empty($application["business_permit_number"]) ? "Business permit number" : "Application number" ?></dt><dd><?= htmlspecialchars(!empty($application["business_permit_number"]) ? $application["business_permit_number"] : $application["application_number"]) ?></dd></div>
            <div class="application-fact"><dt>Application type</dt><dd><?= htmlspecialchars(ucfirst($application["application_type"])) ?></dd></div>
            <div class="application-fact"><dt>Date submitted</dt><dd><?= htmlspecialchars($application["application_date"]) ?></dd></div>
            <div class="application-fact"><dt>Last updated</dt><dd><?= htmlspecialchars($application["updated_at"]) ?></dd></div>
        </dl>
        <?php if (!empty($application["remarks"])): ?>
            <div class="application-remarks"><strong>Latest remarks</strong><br><?= nl2br(htmlspecialchars($application["remarks"])) ?></div>
        <?php endif; ?>
    </section>

    <section class="application-detail-section" aria-labelledby="documents-title">
        <h2 id="documents-title">Applicant Documents</h2>
        <?php if ($application_documents === []): ?>
            <p>No documents were uploaded for this application.</p>
        <?php else: ?>
            <ul class="application-documents">
                <?php foreach ($application_documents as $document): ?>
                    <li>
                        <span><?= htmlspecialchars($document["document_label"]) ?></span>
                        <div><a href="download_application_document.php?id=<?= (int) $document["id"] ?>"><?= htmlspecialchars($document["original_name"]) ?></a><small><?= htmlspecialchars($document["uploaded_at"]) ?></small></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <?php if ($can_replace_documents): ?>
        <section class="application-correction-edit" id="replace-corrected-documents" aria-labelledby="replace-corrected-documents-title">
            <h2 id="replace-corrected-documents-title">Replace documents requested by the assessor</h2>
            <p>Choose a corrected PDF, JPG, or PNG for any document below. Files must be no larger than 10 MB. You only need to select files you are replacing; at least one corrected file is required to submit.</p>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="replace_corrected_documents" value="1">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["application_correction_csrf"]) ?>">
                <div class="correction-upload-list">
                    <?php foreach (array_keys($correction_document_keys) as $requirement_key): ?>
                        <?php
                            $current_document = null;
                            foreach ($application_documents as $document) {
                                if ($document["requirement_key"] === $requirement_key) {
                                    $current_document = $document;
                                    break;
                                }
                            }
                        ?>
                        <div class="correction-upload-item">
                            <label for="corrected-document-<?= htmlspecialchars($requirement_key) ?>"><?= htmlspecialchars($required_documents[$requirement_key]) ?></label>
                            <?php if ($current_document !== null): ?>
                                <a href="download_application_document.php?id=<?= (int) $current_document["id"] ?>" target="_blank" rel="noopener noreferrer">Current file: <?= htmlspecialchars($current_document["original_name"]) ?></a>
                            <?php else: ?>
                                <span>No file is currently on record for this requirement.</span>
                            <?php endif; ?>
                            <input id="corrected-document-<?= htmlspecialchars($requirement_key) ?>" type="file" name="documents[<?= htmlspecialchars($requirement_key) ?>]" accept="<?= $requirement_key === "business_premises_photo" ? "image/jpeg,image/png" : ".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
                <button class="correction-submit" type="submit">Submit corrected documents</button>
            </form>
        </section>
    <?php endif; ?>

    <?php if (in_array($role, ["admin", "applicant", "user"], true)): ?>
        <section class="application-detail-section" aria-labelledby="review-standards-title">
            <h2 id="review-standards-title"><?= in_array($role, ["applicant", "user"], true) ? "Review Feedback" : "Assessor and Inspector Standards" ?></h2>
            <?php if ($review_checklist === []): ?>
                <p>No assessor or inspector checklist results have been recorded.</p>
            <?php else: ?>
                <div class="application-checklists">
                    <?php foreach (["assessor" => "Assessor checklist", "inspector" => "Inspector checklist"] as $review_role => $heading): ?>
                        <div>
                            <h3><?= htmlspecialchars($heading) ?></h3>
                            <ul>
                                <?php foreach ($review_checklist as $item): ?>
                                    <?php if ($item["reviewer_role"] !== $review_role) { continue; } ?>
                                    <li><strong><?= htmlspecialchars($item["requirement_label"]) ?>:</strong> <?= $item["result"] === "passed" ? "Passed" : "Needs correction" ?><?php if ($item["notes"] !== null && $item["notes"] !== ""): ?><br><?= nl2br(htmlspecialchars($item["notes"])) ?><?php endif; ?> <small>(<?= htmlspecialchars($item["reviewed_at"]) ?>)</small></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="application-detail-section" aria-labelledby="fee-assessment-title">
        <h2 id="fee-assessment-title">Fee Assessment</h2>
        <?php if ($assessment === null): ?>
            <p>Fee details will appear here after the assessor completes the assessment.</p>
        <?php else: ?>
            <div class="fee-assessment">
                <table>
                    <tbody>
                        <tr><th scope="row">Permit Fee</th><td>PHP <?= number_format((float) $assessment["permit_fee"], 2) ?></td></tr>
                        <tr><th scope="row">Business Tax</th><td>PHP <?= number_format((float) $assessment["business_tax"], 2) ?></td></tr>
                        <tr><th scope="row">Other Fees</th><td>PHP <?= number_format((float) $assessment["other_fees"], 2) ?></td></tr>
                        <tr class="fee-total"><th scope="row">Total Assessed</th><td>PHP <?= number_format((float) $assessment["total_amount"], 2) ?></td></tr>
                    </tbody>
                </table>
                <p class="fee-assessment-note">Assessed on <?= htmlspecialchars($assessment["created_at"]) ?>. This amount is not proof of payment.</p>
                <a class="fee-receipt-link" href="print_assessment_receipt.php?id=<?= (int) $application_id ?>">View / Print Fee Assessment</a>
            </div>
        <?php endif; ?>
    </section>

    <section class="application-detail-section" aria-labelledby="application-progress-title">
        <h2 id="application-progress-title">Application Progress</h2>
        <ol class="application-progress">
            <?php foreach ($application_stages as $stage_key => $stage_label): ?>
                <?php
                    $stage_index = array_search($stage_key, array_keys($application_stages), true);
                    $is_current_stage = $current_stage_index !== false && $stage_index === $current_stage_index;
                    $is_complete_stage = $current_stage_index !== false && $stage_index < $current_stage_index;
                    $stage_classes = $is_current_stage ? "is-current" : ($is_complete_stage ? "is-complete" : "");
                ?>
                <li class="<?= $stage_classes ?>" <?= $is_current_stage ? 'aria-current="step"' : "" ?>><?= htmlspecialchars($stage_label) ?></li>
            <?php endforeach; ?>
        </ol>
        <?php if ($application_status === "for_reinspection"): ?>
            <p class="application-remarks"><strong>For reinspection:</strong> The inspector has requested a follow-up visit.</p>
        <?php elseif ($application_status === "rejected"): ?>
            <p class="application-remarks"><strong>Application rejected.</strong> Review the latest remarks above for details.</p>
        <?php endif; ?>
    </section>

</main>

</body>

</html>