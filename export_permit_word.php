<?php

session_start();
require_once __DIR__ . "/db.php";

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    exit("Please login first.");
}
if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access denied.");
}

$permit_id = (int) ($_GET["id"] ?? 0);
$stmt = $conn->prepare("
    SELECT bp.permit_number, bp.issue_date, bp.expiry_date,
        bp.print_title, bp.print_subtitle, bp.print_intro,
        bp.print_footer, bp.print_office_name,
        b.business_name, b.owner_name, b.business_type,
        b.business_address, b.barangay, b.municipality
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

$title = trim((string) ($permit["print_title"] ?? "")) ?: "Business Permit";
$subtitle = trim((string) ($permit["print_subtitle"] ?? "")) ?: "Permission to operate a business within Isabela";
$intro = trim((string) ($permit["print_intro"] ?? "")) ?: "This permit is issued to {{business_name}} under the ownership of {{owner_name}}, subject to applicable local requirements.";
$intro = strtr($intro, [
    "{{business_name}}" => (string) $permit["business_name"],
    "{{owner_name}}" => (string) $permit["owner_name"],
    "{{permit_number}}" => (string) $permit["permit_number"],
    "{{issue_date}}" => (string) $permit["issue_date"],
    "{{expiry_date}}" => (string) $permit["expiry_date"],
    "{{business_type}}" => (string) $permit["business_type"],
    "{{business_address}}" => (string) $permit["business_address"],
]);
$office = trim((string) ($permit["print_office_name"] ?? "")) ?: "BIZEASE Isabela";
$footer = trim((string) ($permit["print_footer"] ?? "")) ?: "BIZEASE ISABELA - BUSINESS PERMIT";
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
$filename = "permit-" . preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $permit["permit_number"]) . ".doc";

header("Content-Type: application/msword; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
header("Cache-Control: no-store, no-cache, must-revalidate");

echo "\xEF\xBB\xBF";
?>
<!doctype html>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40" lang="en">
<head>
<meta charset="utf-8">
<title><?= $escape($title) ?></title>
<!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom></w:WordDocument></xml><![endif]-->
<style>
@page { size: 8.5in 13in; margin: .65in; }
body { color:#203a31; font-family: Georgia, 'Times New Roman', serif; }
.permit { width:100%; min-height:10.5in; padding:.45in; border:3px double #285b46; text-align:center; }
.office { margin:0 0 8px; color:#52645b; font: bold 10pt Arial,sans-serif; text-transform:uppercase; }
h1 { margin:8px 0; color:#203a31; font-size:26pt; font-weight:normal; }
.subtitle { margin:0 0 24px; color:#68746e; font:11pt Arial,sans-serif; }
.number { margin:18px auto; padding:10px; border-top:1px solid #b88c3d; border-bottom:1px solid #b88c3d; font:bold 18pt Arial,sans-serif; }
.copy { max-width:6in; margin:20px auto; font-size:12pt; line-height:1.6; }
table { width:100%; margin:22px 0; border-collapse:collapse; text-align:left; font:10pt Arial,sans-serif; }
th,td { width:50%; padding:10px; border:1px solid #d8ded5; }
th { color:#68746e; font-size:8pt; text-transform:uppercase; }
.validity { margin-top:18px; font:10pt Arial,sans-serif; }
.signature { width:2.8in; margin:55px 0 0 auto; padding-top:8px; border-top:1px solid #607067; font:10pt Arial,sans-serif; }
.footer { margin-top:30px; padding-top:10px; border-top:1px solid #d8ded5; color:#68746e; font:8pt Arial,sans-serif; }
</style>
</head>
<body>
<div class="permit">
<p class="office"><?= $escape($office) ?></p>
<h1><?= $escape($title) ?></h1>
<p class="subtitle"><?= $escape($subtitle) ?></p>
<div class="number">PERMIT NO. <?= $escape($permit["permit_number"]) ?></div>
<p class="copy"><?= nl2br($escape($intro)) ?></p>
<table>
<tr><th>Business Name</th><td><?= $escape($permit["business_name"]) ?></td></tr>
<tr><th>Owner</th><td><?= $escape($permit["owner_name"] ?: "Not provided") ?></td></tr>
<tr><th>Business Type</th><td><?= $escape($permit["business_type"]) ?></td></tr>
<tr><th>Business Address</th><td><?= $escape($permit["business_address"]) ?></td></tr>
<tr><th>Barangay</th><td><?= $escape($permit["barangay"]) ?></td></tr>
<tr><th>Municipality</th><td><?= $escape($permit["municipality"]) ?></td></tr>
</table>
<p class="validity"><strong>Valid from:</strong> <?= $escape($permit["issue_date"]) ?> &nbsp;&nbsp; <strong>Valid until:</strong> <?= $escape($permit["expiry_date"]) ?></p>
<div class="signature"><strong>Authorized Approving Officer</strong><br><?= $escape($office) ?></div>
<div class="footer"><?= $escape($footer) ?></div>
</div>
</body>
</html>
