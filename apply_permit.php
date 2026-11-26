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

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));

if (!in_array($role, ["applicant", "user"], true)) {
    die("Access denied.");
}

$user_id = $_SESSION["user_id"];


/*
|--------------------------------------------------------------------------
| Get business ID
|--------------------------------------------------------------------------
*/

$business_id = isset($_GET["business_id"])
    ? (int) $_GET["business_id"]
    : 0;


/*
|--------------------------------------------------------------------------
| Verify that the business belongs to the logged-in applicant
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        id,
        business_name,
        owner_name,
        business_type,
        business_address,
        barangay,
        municipality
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

$stmt->close();


$message = "";

$document_requirements = require __DIR__ . "/permit_requirements.php";


/*
|--------------------------------------------------------------------------
| Submit application
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $application_type = strtolower(trim((string) ($_POST["application_type"] ?? "")));
    $requirements = $document_requirements[$application_type] ?? null;
    $uploaded_documents = [];

    if ($requirements === null) {
        $message = "Choose a valid application type.";
    } else {
        $allowed_mime_types = [
            "application/pdf" => "pdf",
            "image/jpeg" => "jpg",
            "image/png" => "png",
        ];
        $max_file_size = 10 * 1024 * 1024;
        $upload_errors = [];
        $file_info = finfo_open(FILEINFO_MIME_TYPE);

        foreach ($requirements as $key => $label) {
            $upload_error = $_FILES["documents"]["error"][$key] ?? UPLOAD_ERR_NO_FILE;
            if ($upload_error !== UPLOAD_ERR_OK) {
                $upload_errors[] = $label;
                continue;
            }

            $temporary_path = $_FILES["documents"]["tmp_name"][$key];
            $file_size = (int) $_FILES["documents"]["size"][$key];
            $mime_type = finfo_file($file_info, $temporary_path);

            $is_business_photo = $key === "business_premises_photo";
            if (
                $file_size <= 0
                || $file_size > $max_file_size
                || !isset($allowed_mime_types[$mime_type])
                || ($is_business_photo && !in_array($mime_type, ["image/jpeg", "image/png"], true))
            ) {
                $upload_errors[] = $label . ($is_business_photo ? " (JPG or PNG up to 10 MB)" : " (PDF, JPG, or PNG up to 10 MB)");
                continue;
            }

            $uploaded_documents[$key] = [
                "label" => $label,
                "temporary_path" => $temporary_path,
                "original_name" => basename(str_replace("\\", "/", $_FILES["documents"]["name"][$key])),
                "mime_type" => $mime_type,
                "stored_name" => bin2hex(random_bytes(24)) . "." . $allowed_mime_types[$mime_type],
            ];
        }

        if ($file_info !== false) {
            finfo_close($file_info);
        }

        if ($upload_errors !== []) {
            $message = "Upload each required file as a PDF, JPG, or PNG no larger than 10 MB: " . implode(", ", $upload_errors) . ".";
        } else {
            $application_number = "BIZEASE-" . date("Y") . "-" . random_int(100000, 999999);
            $upload_directory = __DIR__ . DIRECTORY_SEPARATOR . "private_uploads";
            $moved_files = [];
            $conn->begin_transaction();

            try {
                $stmt = $conn->prepare("
                    INSERT INTO permit_applications
                        (business_id, application_number, application_type, application_date, status)
                    VALUES (?, ?, ?, CURDATE(), 'submitted')
                ");
                $stmt->bind_param("iss", $business_id, $application_number, $application_type);
                if (!$stmt->execute()) {
                    throw new RuntimeException("Application insert failed.");
                }
                $application_id = $conn->insert_id;
                $stmt->close();

                if (!is_dir($upload_directory) && !mkdir($upload_directory, 0700, true) && !is_dir($upload_directory)) {
                    throw new RuntimeException("Upload folder unavailable.");
                }

                $document_stmt = $conn->prepare("
                    INSERT INTO application_documents
                        (application_id, requirement_key, document_label, original_name, stored_name, mime_type)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                foreach ($uploaded_documents as $key => $document) {
                    $destination = $upload_directory . DIRECTORY_SEPARATOR . $document["stored_name"];
                    if (!move_uploaded_file($document["temporary_path"], $destination)) {
                        throw new RuntimeException("A document could not be stored.");
                    }
                    $moved_files[] = $destination;

                    $document_stmt->bind_param(
                        "isssss",
                        $application_id,
                        $key,
                        $document["label"],
                        $document["original_name"],
                        $document["stored_name"],
                        $document["mime_type"]
                    );
                    if (!$document_stmt->execute()) {
                        throw new RuntimeException("A document record could not be saved.");
                    }
                }

                $document_stmt->close();
                $conn->commit();
                $_SESSION["application_success_message"] = "Application submitted successfully. Your application number is " . $application_number;
                header("Location: my_applications.php");
                exit;
            } catch (Throwable $error) {
                $conn->rollback();
                foreach ($moved_files as $moved_file) {
                    if (is_file($moved_file)) {
                        unlink($moved_file);
                    }
                }
                error_log("Permit application upload failed: " . $error->getMessage());
                $message = "The application could not be submitted. Please try again or contact the permit office.";
            }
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
        Apply for Permit - BIZEASE
    </title>

    <link rel="stylesheet"
          href="style.css">
    <link rel="stylesheet" href="apply_permit.css?v=20261108-aligned-upload-tiles">
    <link rel="stylesheet" href="business_view.css?v=20260922">
    <style>
        .permit-document-group { display: grid; gap: 13px; margin: 18px 0; padding: 18px; border: 1px solid #d9e7cf; border-radius: 12px; background: #fff; }
        .permit-document-group[hidden] { display: none; }
        .permit-document-group h3 { margin: 0; color: #435d2a; }
        .permit-document-group p, .permit-document-note { margin: 0; color: #607168; font-size: 13px; line-height: 1.5; }
        .permit-document-group .field-wide { display: grid; gap: 6px; }
        .permit-document-group label { color: #35452c; font-size: 13px; font-weight: 700; }
        .permit-file-drop { position: relative; display: grid; min-height: 86px; align-content: center; gap: 5px; padding: 14px; border: 1px dashed #91a982; border-radius: 9px; color: #435d2a; background: #f9fbf7; text-align: center; cursor: pointer; }
        .permit-file-drop:hover { border-color: #526d31; background: #edf4df; }
        .permit-file-drop:focus-within { outline: 3px solid rgba(82,109,49,.24); outline-offset: 2px; }
        .permit-file-drop.is-invalid { border-color: #b13c35; background: #fff6f4; }
        .permit-file-prompt { font-weight: 700; }
        .permit-file-name, .permit-file-status { color: #607168; font-size: 12px; overflow-wrap: anywhere; }
        .permit-file-status:empty { display: none; }
        .permit-file-drop input[type="file"] { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; clip-path: inset(50%); }
        .permit-document-note { margin: 0 0 14px; }
        .permit-back-link { display: inline-flex; align-items: center; min-height: 36px; margin-bottom: 16px; padding: 0 12px; border: 1px solid rgba(255,255,255,.5); border-radius: 8px; color: #fff; background: rgba(255,255,255,.12); font-size: 12px; font-weight: 700; text-decoration: none; }
        .permit-back-link:hover { color: #fff; background: rgba(255,255,255,.2); }
        .permit-back-link:focus-visible { outline: 3px solid #f8d978; outline-offset: 3px; }
    </style>

</head>

<body class="permit-page business-detail-page">

<div class="container workspace">

    <div class="workspace-header permit-legacy-header">
        <div>
            <h1>BIZEASE_Isabela</h1>
            <h2>Business Permit Application</h2>
        </div>
        <span class="role-badge">Applicant</span>
    </div>

    <p class="welcome permit-legacy-welcome">
        Welcome,
        <strong>
            <?= htmlspecialchars($_SESSION["full_name"]) ?>
        </strong>
    </p>

    <?php if ($message !== ""): ?>
        <p class="message"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <div class="business-card business-detail-card">
        <div class="business-detail-card__top">
            <div><a class="permit-back-link" href="my_businesses.php">Back to My Businesses</a><p class="eyebrow">BUSINESS INFORMATION</p><h2><?= htmlspecialchars($business["business_name"]) ?></h2><p>Choose an application type to continue.</p></div>
            <span class="status-pill">Ready to apply</span>
        </div>
        <div class="detail-grid permit-info-grid">
            <p class="detail-block permit-info">
                <strong>Business Name:</strong>
                <?= htmlspecialchars($business["business_name"]) ?>
            </p>
            <p class="detail-block permit-info">
                <strong>Owner:</strong>
                <?= htmlspecialchars($business["owner_name"]) ?>
            </p>
            <p class="detail-block permit-info">
                <strong>Business Type:</strong>
                <?= htmlspecialchars($business["business_type"]) ?>
            </p>
            <p class="detail-block field-wide permit-info">
                <strong>Address:</strong>
                <?= htmlspecialchars($business["business_address"]) ?>,
                <?= htmlspecialchars($business["barangay"]) ?>,
                <?= htmlspecialchars($business["municipality"]) ?>
            </p>
        </div>

        <div class="permit-selection">
        <h3>Application Type</h3>
        <form method="POST" class="stack-form permit-form" enctype="multipart/form-data">
            <div class="form-grid">
                <div class="field-wide">
                    <label for="application-type">Application Type</label>
                    <select id="application-type" name="application_type" required>
                        <option value="new" <?= ($_POST["application_type"] ?? "new") === "new" ? "selected" : "" ?>>New Business Permit</option>
                        <option value="renewal" <?= ($_POST["application_type"] ?? "") === "renewal" ? "selected" : "" ?>>Renewal</option>
                    </select>
                </div>
            </div>

            <div class="permit-document-group" data-application-type="new">
                <h3>Required documents for a new permit</h3>
                <p>Choose a clear PDF, JPG, or PNG file for each item, except the business place/store photo, which must be JPG or PNG. Maximum size: 10 MB per file.</p>
                <?php foreach ($document_requirements["new"] as $key => $label): ?>
                    <div class="field-wide">
                        <span><?= htmlspecialchars($label) ?></span>
                        <label class="permit-file-drop" for="document-new-<?= htmlspecialchars($key) ?>">
                            <span class="permit-file-prompt">Click to choose a file</span>
                            <span class="permit-file-name">No file selected</span>
                            <span class="permit-file-status" aria-live="polite"></span>
                            <input id="document-new-<?= htmlspecialchars($key) ?>" type="file" name="documents[<?= htmlspecialchars($key) ?>]" accept="<?= $key === "business_premises_photo" ? "image/jpeg,image/png" : "application/pdf,image/jpeg,image/png" ?>" required>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="permit-document-group" data-application-type="renewal" hidden>
                <h3>Required documents for a renewal</h3>
                <p>Choose a clear PDF, JPG, or PNG file for each item, except the business place/store photo, which must be JPG or PNG. Maximum size: 10 MB per file.</p>
                <?php foreach ($document_requirements["renewal"] as $key => $label): ?>
                    <div class="field-wide">
                        <span><?= htmlspecialchars($label) ?></span>
                        <label class="permit-file-drop" for="document-renewal-<?= htmlspecialchars($key) ?>">
                            <span class="permit-file-prompt">Click to choose a file</span>
                            <span class="permit-file-name">No file selected</span>
                            <span class="permit-file-status" aria-live="polite"></span>
                            <input id="document-renewal-<?= htmlspecialchars($key) ?>" type="file" name="documents[<?= htmlspecialchars($key) ?>]" accept="<?= $key === "business_premises_photo" ? "image/jpeg,image/png" : "application/pdf,image/jpeg,image/png" ?>" required disabled>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>

            <p class="permit-document-note">Additional documents may be requested by the Isabela Business Permits and Licensing Office.</p>

            <div class="submit-row business-detail-actions">
                <button type="submit">Submit Permit Application</button>
            </div>
        </form></div>
    </div>

</div>

<script>
    const applicationTypeSelect = document.getElementById("application-type");
    const documentGroups = document.querySelectorAll(".permit-document-group");
    const maximumFileSize = 10 * 1024 * 1024;

    document.querySelectorAll(".permit-file-drop").forEach((dropZone) => {
        const input = dropZone.querySelector("input[type='file']");
        const fileName = dropZone.querySelector(".permit-file-name");
        const fileStatus = dropZone.querySelector(".permit-file-status");

        input.addEventListener("change", () => {
            const file = input.files[0];
            dropZone.classList.remove("is-invalid");
            fileStatus.textContent = "";
            if (!file) {
                fileName.textContent = "No file selected";
                return;
            }

            const isBusinessPhoto = input.name === "documents[business_premises_photo]";
            const supportedExtension = isBusinessPhoto
                ? /\.(jpe?g|png)$/i.test(file.name)
                : /\.(pdf|jpe?g|png)$/i.test(file.name);
            const supportedMime = isBusinessPhoto
                ? ["image/jpeg", "image/png"].includes(file.type)
                : ["application/pdf", "image/jpeg", "image/png"].includes(file.type);
            if (!supportedExtension || (file.type && !supportedMime)) {
                input.value = "";
                fileName.textContent = "No file selected";
                fileStatus.textContent = isBusinessPhoto ? "Choose a JPG or PNG image." : "Choose a PDF, JPG, or PNG file.";
                dropZone.classList.add("is-invalid");
                return;
            }
            if (file.size > maximumFileSize) {
                input.value = "";
                fileName.textContent = "No file selected";
                fileStatus.textContent = "Each file must be 10 MB or smaller.";
                dropZone.classList.add("is-invalid");
                return;
            }

            fileName.textContent = `${file.name} (${(file.size / 1048576).toFixed(2)} MB)`;
        });
    });

    function updateDocumentRequirements() {
        documentGroups.forEach((group) => {
            const isActive = group.dataset.applicationType === applicationTypeSelect.value;
            group.hidden = !isActive;
            group.querySelectorAll("input[type='file']").forEach((input) => {
                input.disabled = !isActive;
                input.required = isActive;
            });
        });
    }

    applicationTypeSelect.addEventListener("change", updateDocumentRequirements);
    updateDocumentRequirements();
</script>

</body>

</html>
