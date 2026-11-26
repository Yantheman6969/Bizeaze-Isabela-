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
| Only assessors
|--------------------------------------------------------------------------
*/

if ($_SESSION["role"] !== "assessor") {

    die("Access denied.");

}


$assessor_id = $_SESSION["user_id"];


$application_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;


$message = "";
$checklist_results = [];

$assessment_checklist = [
    "business_registration" => "DTI / SEC / CDA registration matches the applicant and business.",
    "applicant_identity" => "Applicant's valid government-issued ID is clear and matches the business owner.",
    "barangay_clearance" => "Barangay business clearance is present and valid.",
    "address_and_zoning" => "Proof of business address and premises photo match the location recorded on the profile and map.",
    "fire_safety_documents" => "Required fire safety certificate is present and current.",
    "fee_assessment" => "Permit fee and business tax are calculated from the submitted details.",
];

$assessment_document_keys = [
    "business_registration" => ["business_registration", "previous_permit"],
    "applicant_identity" => ["valid_id"],
    "barangay_clearance" => ["barangay_clearance"],
    "address_and_zoning" => ["business_address", "business_premises_photo"],
    "fire_safety_documents" => ["fire_safety"],
    "fee_assessment" => ["gross_sales"],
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

        permit_applications.application_type,

        permit_applications.status,

        businesses.business_name,

        businesses.owner_name,

        businesses.business_type,

        businesses.business_address

    FROM permit_applications

    INNER JOIN businesses

        ON permit_applications.business_id
        = businesses.id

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

$stmt->close();

if (!in_array($application["status"], ["submitted", "under_review", "for_assessment"], true)) {
    http_response_code(409);
    exit("This application is no longer available for assessment.");
}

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

$documents_by_requirement = [];
foreach ($application_documents as $document) {
    $documents_by_requirement[$document["requirement_key"]][] = $document;
}


/*
|--------------------------------------------------------------------------
| Process assessment
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $checklist_results = $_POST["checklist"] ?? [];
    foreach ($assessment_checklist as $key => $label) {
        if (!in_array($checklist_results[$key] ?? "", ["passed", "needs_correction"], true)) {
            $message = "Select a result for every assessor standard.";
            break;
        }
    }

    $fee_inputs = [
        "permit_fee" => $_POST["permit_fee"] ?? "",
        "business_tax_rate" => $_POST["business_tax_rate"] ?? "",
        "other_fees" => $_POST["other_fees"] ?? "",
    ];
    foreach ($fee_inputs as $fee) {
        if (!is_numeric($fee) || (float) $fee < 0) {
            $message = "Enter valid non-negative assessment amounts.";
            break;
        }
    }

    if ($message === "") {
        $permit_fee = (float) $fee_inputs["permit_fee"];
        $business_tax_rate = (float) $fee_inputs["business_tax_rate"];
        $business_tax = $permit_fee * ($business_tax_rate / 100);
        $other_fees = (float) $_POST["other_fees"] ?? 0;
        $total_amount = $permit_fee + $business_tax + $other_fees;
        $remarks = trim((string) ($_POST["remarks"] ?? ""));
        $all_passed = !in_array("needs_correction", $checklist_results, true);
        $next_status = $all_passed ? "for_inspection" : "needs_correction";

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("
                INSERT INTO assessments
                    (application_id, assessor_id, permit_fee, business_tax, other_fees, total_amount, status, remarks)
                VALUES (?, ?, ?, ?, ?, ?, 'assessed', ?)
            ");
            $stmt->bind_param("iidddds", $application_id, $assessor_id, $permit_fee, $business_tax, $other_fees, $total_amount, $remarks);
            if (!$stmt->execute()) {
                throw new RuntimeException("Assessment could not be saved.");
            }
            $stmt->close();

            $check_stmt = $conn->prepare("
                INSERT INTO application_checklist_items
                    (application_id, reviewer_role, requirement_key, requirement_label, result, notes, reviewer_id)
                VALUES (?, 'assessor', ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    requirement_label = VALUES(requirement_label),
                    result = VALUES(result),
                    notes = VALUES(notes),
                    reviewer_id = VALUES(reviewer_id)
            ");
            foreach ($assessment_checklist as $key => $label) {
                $result_value = $checklist_results[$key];
                $notes = trim((string) ($_POST["checklist_notes"][$key] ?? ""));
                $check_stmt->bind_param("issssi", $application_id, $key, $label, $result_value, $notes, $assessor_id);
                if (!$check_stmt->execute()) {
                    throw new RuntimeException("Assessor checklist could not be saved.");
                }
            }
            $check_stmt->close();

            $update = $conn->prepare("UPDATE permit_applications SET status = ? WHERE id = ?");
            $update->bind_param("si", $next_status, $application_id);
            if (!$update->execute()) {
                throw new RuntimeException("Application status could not be updated.");
            }
            $update->close();
            $conn->commit();

            $_SESSION["assessment_success_message"] = $all_passed
                ? "Assessment completed. All assessor standards passed; the application is now for inspection."
                : "Assessment saved. The application has been returned to the applicant for correction and will not proceed to inspection.";
            header("Location: assessor_applications.php");
            exit;
        } catch (Throwable $error) {
            $conn->rollback();
            error_log("Assessment save failed: " . $error->getMessage());
            $message = "The assessment could not be saved. Please try again.";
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
        Assess Application - BIZEASE
    </title>

    <link rel="stylesheet"
          href="style.css?v=20261016">
    <link rel="stylesheet" href="assessor_green.css?v=20260925">
    <style>
        body.admin-review-page { background: #eff6ea; }
        body.admin-review-page.assessor-green .dashboard-main { width: calc(100% - 32px); max-width: none; padding-top: 32px; }
        body.admin-review-page.assessor-green .review-layout { width: 100%; max-width: none; margin: 36px auto; padding: 0; overflow: hidden; border: 1px solid #d9e7cf; background: #f7faf5; border-radius: 18px; box-shadow: 0 14px 34px rgba(55,86,49,.12); }
        .assessment-header { width: 100%; margin: 0; padding: 26px 28px 18px; background: #526d31 !important; }
        .assessment-header__back { display:inline-flex; align-items:center; margin:0 0 18px; padding:8px 12px; border:1px solid rgba(255,255,255,.55); border-radius:8px; color:#fff; background:rgba(255,255,255,.12); font-size:12px; font-weight:700; text-decoration:none; }
        .assessment-header__back:hover { color:#263a28; background:#f8d978; }
        .assessment-header__back:focus-visible { outline:3px solid #f8d978; outline-offset:3px; }
        .admin-review-page .assessment-header > h1 { margin: 0; padding: 0 0 8px; color: #f8d978 !important; border: 0; background: transparent !important; font-size: 30px; font-weight: 800; letter-spacing: .02em; }
        .admin-review-page .assessment-header__location { color: #fff !important; }
        .admin-review-page .assessment-header > h2 { margin: 0; padding: 0; color: #fff !important; background: transparent !important; font-size: 16px; font-weight: 700; }
        .admin-review-page .review-layout > hr { display: none; }
        .admin-review-page .review-layout > h3 { margin: 0; padding: 17px 22px; color: #435d2a; background: #edf4df; border-top: 1px solid #d9e7cf; }
        .assessment-business-facts { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; padding: 12px 20px 16px; }
        .admin-review-page .assessment-business-facts > p { min-width: 0; min-height: 88px; margin: 0; padding: 15px; border: 1px solid #d9e7cf; border-radius: 12px; background: #f0f7e9; overflow-wrap: anywhere; }
        .admin-review-page .assessment-business-facts strong { display: block; margin-bottom: 6px; color: #435d2a; font-size: 10px; letter-spacing: .08em; text-transform: uppercase; }
        .admin-review-page .assessment-form { display: block; margin: 0; padding: 20px; background: #edf4df; }
        .admin-review-page .assessment-fee-row { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .admin-review-page .assessment-checklist-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; align-items: stretch; }
        .admin-review-page .assessment-checklist-grid > .assessment-field-wide { grid-column: auto; min-width: 0; }
        .admin-review-page .assessment-field { display:flex; flex-direction:column; }
        .admin-review-page .assessment-field > label { min-height:3em; line-height:1.5; }
        .admin-review-page .assessment-standard-content { display:grid; grid-template-columns:minmax(0, 1fr); gap:14px; align-items:stretch; flex:1; }
        .admin-review-page .assessment-standard-content.has-evidence { grid-template-columns:minmax(130px, .8fr) minmax(0, 1.2fr); }
        .admin-review-page .assessment-standard-inputs { display:grid; grid-template-rows:auto minmax(72px, 1fr); gap:10px; min-width:0; }
        .admin-review-page .assessment-standard-inputs select,
        .admin-review-page .assessment-standard-inputs textarea { width:100%; min-width:0; margin:0; }
        .admin-review-page .assessment-standard-inputs textarea { height:100%; resize:vertical; }
        .admin-review-page .assessment-standard-evidence { display:grid; align-content:start; gap:10px; min-width:0; padding-left:14px; border-left:1px solid #d9e7cf; }
        .admin-review-page .assessment-document { display:grid; justify-items:start; gap:6px; color:#435d2a; font-size:12px; font-weight:700; overflow-wrap:anywhere; }
        .admin-review-page .assessment-document img { display:block; width:100%; height:100px; border:1px solid #d9e7cf; border-radius:8px; background:#fff; object-fit:contain; }
        .admin-review-page .assessment-field, .admin-review-page .assessment-field:nth-child(2), .admin-review-page .assessment-field:nth-child(3), .admin-review-page .assessment-field-wide { padding: 15px; border: 1px solid #d9e7cf; border-radius: 12px; background: #f0f7e9; }
        .admin-review-page .assessment-field-wide { grid-column: 1 / -1; }
        .admin-review-page .assessment-field label { display: block; margin-bottom: 7px; color: #435d2a; font-size: 10px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
        .admin-review-page .assessment-field input, .admin-review-page .assessment-field select, .admin-review-page .assessment-field textarea { width: 100%; margin: 0; padding: 11px; border: 1px solid #c7d7bf; border-radius: 9px; background: #fff; }
        .admin-review-page .assessment-field textarea { min-height: 100px; }
        .admin-review-page .assessment-submit { margin-top: 14px; }
        .admin-review-page .assessment-submit button { width: 100%; padding: 14px; border: 0; border-radius: 9px; color: #fff; background: #526d31; font-weight: 700; }
        .admin-review-page .review-layout > a { display: inline-block; margin: 20px; padding: 10px 14px; color: #435d2a; border: 1px solid #cdddc2; border-radius: 9px; background: #fff; font-weight: 700; }
        .admin-review-page .assessment-header > h1,
        .admin-review-page .assessment-header > h2 { display: block; width: 100%; }
        @media (max-width: 1100px) { .assessment-business-facts { grid-template-columns: repeat(2, minmax(0, 1fr)); }.admin-review-page .assessment-checklist-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 650px) { body.admin-review-page.assessor-green .dashboard-main { width: calc(100% - 28px); padding-top: 24px; }.admin-review-page .assessment-fee-row,.admin-review-page .assessment-checklist-grid { grid-template-columns: 1fr; }.assessment-business-facts { grid-template-columns: 1fr; padding:12px 16px; }.admin-review-page .assessment-standard-content.has-evidence { grid-template-columns:1fr; }.admin-review-page .assessment-standard-evidence { padding:12px 0 0; border-top:1px solid #d9e7cf; border-left:0; } }
    </style>

</head>

<body class="admin-list-page admin-review-page assessor-green">
<div class="app-shell">
    <main class="dashboard-main legacy-main">
<div class="container review-layout">

    <div class="assessment-header">
        <a class="assessment-header__back" href="assessor_applications.php">← Back to Applications</a>
        <h1>BIZEASE<span class="assessment-header__location">_Isabela</span></h1>
        <h2>Assess Business Permit</h2>
    </div>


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


    <div class="assessment-business-facts">
    <p>

        <strong>
            Business:
        </strong><br>

        <?= htmlspecialchars(
            $application["business_name"]
        ) ?>

    </p>


    <p>

        <strong>
            Owner:
        </strong><br>

        <?= htmlspecialchars(
            $application["owner_name"]
        ) ?>

    </p>


    <p>

        <strong>
            Business Type:
        </strong><br>

        <?= htmlspecialchars(
            $application["business_type"]
        ) ?>

    </p>


    <p>

        <strong>
            Address:
        </strong><br>

        <?= htmlspecialchars(
            $application["business_address"]
        ) ?>

    </p>

    </div>

    <hr>


    <h3>Assessment</h3>


    <form method="POST" class="assessment-form">

        <h3>Assessor standards</h3>
        <div class="assessment-checklist-grid">
            <?php foreach ($assessment_checklist as $key => $label): ?>
                <?php
                    $related_documents = [];
                    foreach ($assessment_document_keys[$key] ?? [] as $requirement_key) {
                        foreach ($documents_by_requirement[$requirement_key] ?? [] as $document) {
                            $related_documents[] = $document;
                        }
                    }
                ?>
                <div class="assessment-field assessment-field-wide">
                    <label for="check-<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($label) ?></label>
                    <div class="assessment-standard-content<?= $related_documents !== [] ? " has-evidence" : "" ?>">
                        <div class="assessment-standard-inputs">
                            <select id="check-<?= htmlspecialchars($key) ?>" name="checklist[<?= htmlspecialchars($key) ?>]" required>
                                <option value="">Select result</option>
                                <option value="passed" <?= ($checklist_results[$key] ?? "") === "passed" ? "selected" : "" ?>>Passed</option>
                                <option value="needs_correction" <?= ($checklist_results[$key] ?? "") === "needs_correction" ? "selected" : "" ?>>Needs correction</option>
                            </select>
                            <textarea name="checklist_notes[<?= htmlspecialchars($key) ?>]" rows="2" placeholder="Optional notes for this check"></textarea>
                        </div>
                        <?php if ($related_documents !== []): ?>
                            <div class="assessment-standard-evidence" aria-label="Related applicant documents">
                                <?php foreach ($related_documents as $document): ?>
                                    <?php $document_url = "download_application_document.php?id=" . (int) $document["id"]; ?>
                                    <div class="assessment-document">
                                        <span><?= htmlspecialchars($document["document_label"]) ?></span>
                                        <?php if (in_array($document["mime_type"], ["image/jpeg", "image/png"], true)): ?>
                                            <a href="<?= htmlspecialchars($document_url) ?>" target="_blank" rel="noopener">
                                                <img src="<?= htmlspecialchars($document_url) ?>" alt="Preview of <?= htmlspecialchars($document["document_label"]) ?>">
                                                <span><?= htmlspecialchars($document["original_name"]) ?> · Open full image</span>
                                            </a>
                                        <?php else: ?>
                                            <a href="<?= htmlspecialchars($document_url) ?>"><?= htmlspecialchars($document["original_name"]) ?> · Download file</a>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="assessment-fee-row">
        <div class="assessment-field">
        <label>
            Permit Fee
        </label>

        <input
            id="permit_fee"
            type="number"
            name="permit_fee"
            step="0.01"
            min="0"
            value="0"
            required
        >
        </div>

        <div class="assessment-field">
        <label>
            Business Tax Rate (%)
        </label>

        <input
            id="business_tax_rate"
            type="number"
            name="business_tax_rate"
            step="0.01"
            min="0"
            value="0"
            required
        >
        </div>

        <div class="assessment-field">
        <label>
            Business Tax Amount
        </label>

        <input
            id="business_tax_amount"
            type="number"
            name="business_tax"
            step="0.01"
            min="0"
            value="0"
            readonly
            required
        >
        </div>

        <div class="assessment-field">
        <label>
            Other Fees
        </label>

        <input
            id="other_fees"
            type="number"
            name="other_fees"
            step="0.01"
            min="0"
            value="0"
            required
        >
        </div>

        <div class="assessment-field assessment-field-wide">
        <label>
            Remarks
        </label>

        <textarea
            name="remarks"
            rows="5"
        ></textarea>
        </div>
        </div>


        <br>


        <div class="assessment-submit"><button type="submit">

            Complete Assessment

        </button></div>


    </form>


    <br>


</div>
    </main>
</div>

<script>
    const permitFeeInput = document.getElementById('permit_fee');
    const businessTaxRateInput = document.getElementById('business_tax_rate');
    const businessTaxAmountInput = document.getElementById('business_tax_amount');
    const otherFeesInput = document.getElementById('other_fees');

    function syncBusinessTaxAmount() {
        const permitFee = Number.parseFloat(permitFeeInput.value) || 0;
        const businessTaxRate = Number.parseFloat(businessTaxRateInput.value) || 0;
        const businessTaxAmount = permitFee * (businessTaxRate / 100);

        businessTaxAmountInput.value = businessTaxAmount.toFixed(2);
    }

    [permitFeeInput, businessTaxRateInput, otherFeesInput].forEach((input) => {
        if (input) {
            input.addEventListener('input', syncBusinessTaxAmount);
        }
    });

    syncBusinessTaxAmount();
</script>

</body>

</html>
