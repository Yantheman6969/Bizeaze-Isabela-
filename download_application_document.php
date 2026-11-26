<?php

session_start();
require_once "db.php";
require_once __DIR__ . "/application_document_visibility.php";

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    exit("Authentication required.");
}

$document_id = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$stmt = $conn->prepare("
    SELECT
        d.stored_name,
        d.original_name,
        d.mime_type,
        d.requirement_key,
        d.document_label,
        pa.status,
        b.user_id AS applicant_id
    FROM application_documents d
    INNER JOIN permit_applications pa ON pa.id = d.application_id
    INNER JOIN businesses b ON b.id = pa.business_id
    WHERE d.id = ?
");
$stmt->bind_param("i", $document_id);
$stmt->execute();
$document = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$document || is_bir_registration_document($document)) {
    http_response_code(404);
    exit("Document not found.");
}

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$application_status = strtolower((string) $document["status"]);
$is_applicant_owner = in_array($role, ["applicant", "user"], true)
    && (int) $document["applicant_id"] === (int) $_SESSION["user_id"];
$is_assessor = $role === "assessor"
    && in_array($application_status, ["submitted", "under_review", "for_assessment"], true);
$is_inspector = $role === "inspector"
    && in_array($application_status, ["for_inspection", "for_reinspection"], true);

if ($role !== "admin" && !$is_applicant_owner && !$is_assessor && !$is_inspector) {
    http_response_code(403);
    exit("Access denied.");
}

$stored_name = basename((string) $document["stored_name"]);
$file_path = __DIR__ . DIRECTORY_SEPARATOR . "private_uploads" . DIRECTORY_SEPARATOR . $stored_name;
if (!is_file($file_path)) {
    http_response_code(404);
    exit("Document file not found.");
}

$original_name = str_replace(["\r", "\n", "\""], "", basename((string) $document["original_name"]));
$is_image = in_array($document["mime_type"], ["image/jpeg", "image/png"], true);
header("Content-Type: " . $document["mime_type"]);
header("Content-Disposition: " . ($is_image ? "inline" : "attachment") . "; filename=\"" . $original_name . "\"");
header("Content-Length: " . filesize($file_path));
header("X-Content-Type-Options: nosniff");
readfile($file_path);
