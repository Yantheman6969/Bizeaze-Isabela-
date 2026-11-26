<?php

session_start();
require_once __DIR__ . "/db.php";

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    exit("Please login first.");
}

$permit_id = (int) ($_GET["id"] ?? 0);
$stmt = $conn->prepare("
    SELECT bp.permit_number, bp.word_file_path, b.user_id AS applicant_id
    FROM business_permits bp
    INNER JOIN permit_applications pa ON pa.id = bp.application_id
    INNER JOIN businesses b ON b.id = pa.business_id
    WHERE bp.id = ?
");
$stmt->bind_param("i", $permit_id);
$stmt->execute();
$permit = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$permit) {
    http_response_code(404);
    exit("Permit not found.");
}

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$is_applicant_owner = in_array($role, ["applicant", "user"], true)
    && (int) $permit["applicant_id"] === (int) $_SESSION["user_id"];
if ($role !== "admin" && !$is_applicant_owner) {
    http_response_code(403);
    exit("Access denied.");
}

$stored_name = basename((string) ($permit["word_file_path"] ?? ""));
$file_path = __DIR__ . DIRECTORY_SEPARATOR . "private_uploads" . DIRECTORY_SEPARATOR . $stored_name;
if ($stored_name === "" || !is_file($file_path)) {
    http_response_code(404);
    exit("No custom Word permit layout is attached.");
}

$extension = strtolower(pathinfo($stored_name, PATHINFO_EXTENSION));
$content_type = $extension === "docx"
    ? "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
    : "application/msword";
$download_name = "permit-" . preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $permit["permit_number"]) . "." . $extension;

header("Content-Type: " . $content_type);
header("Content-Length: " . (string) filesize($file_path));
header("Content-Disposition: attachment; filename=\"" . $download_name . "\"");
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");
readfile($file_path);
exit;

?>
