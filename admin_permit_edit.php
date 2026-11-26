<?php

session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}
if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access denied.");
}

$permit_id = (int) ($_GET["id"] ?? 0);
if ($permit_id <= 0) {
    http_response_code(400);
    exit("Permit not found.");
}

$stmt = $conn->prepare("
    SELECT bp.id, bp.application_id, bp.permit_number, bp.issue_date, bp.expiry_date,
        bp.status, bp.print_title, bp.print_subtitle, bp.print_intro, bp.print_footer,
        bp.print_office_name, pa.application_number, pa.application_type,
        b.business_name, b.owner_name, b.user_id AS applicant_user_id
    FROM business_permits bp
    INNER JOIN permit_applications pa ON pa.id = bp.application_id
    INNER JOIN businesses b ON b.id = pa.business_id
    WHERE bp.id = ?");
$stmt->bind_param("i", $permit_id);
$stmt->execute();
$permit = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$permit) {
    http_response_code(404);
    exit("Permit not found.");
}

$success_message = "";
$error_message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $permit_number = trim((string) ($_POST["permit_number"] ?? ""));
    $issue_date = trim((string) ($_POST["issue_date"] ?? ""));
    $expiry_date = trim((string) ($_POST["expiry_date"] ?? ""));
    $status = trim((string) ($_POST["status"] ?? ""));
    $print_title = trim((string) ($_POST["print_title"] ?? "")) ?: "Business Permit";
    $print_subtitle = trim((string) ($_POST["print_subtitle"] ?? "")) ?: "Permission to operate a business within Isabela";
    $print_intro = trim((string) ($_POST["print_intro"] ?? "")) ?: "This permit is issued to {{business_name}} under the ownership of {{owner_name}}, subject to applicable local requirements.";
    $print_office_name = trim((string) ($_POST["print_office_name"] ?? "")) ?: "BIZEASE Isabela";
    $print_footer = trim((string) ($_POST["print_footer"] ?? "")) ?: "BIZEASE ISABELA • BUSINESS PERMIT";

    if ($permit_number === "" || $issue_date === "" || $expiry_date === "") {
        $error_message = "Permit number, issue date, and expiry date are required.";
    } elseif (!in_array($status, ["active", "ready_for_pickup"], true)) {
        $error_message = "Choose a valid permit status.";
    } else {
        $update_stmt = $conn->prepare("
            UPDATE business_permits
            SET permit_number = ?, issue_date = ?, expiry_date = ?, status = ?,
                print_title = ?, print_subtitle = ?, print_intro = ?, print_office_name = ?, print_footer = ?
            WHERE id = ?");
        $update_stmt->bind_param("sssssssssi", $permit_number, $issue_date, $expiry_date, $status, $print_title, $print_subtitle, $print_intro, $print_office_name, $print_footer, $permit_id);
        $update_stmt->execute();
        $update_stmt->close();

        if ($status === "ready_for_pickup" && $permit["status"] !== "ready_for_pickup" && !empty($permit["applicant_user_id"])) {
            $notification_stmt = $conn->prepare("
                INSERT INTO user_notifications
                (user_id, related_application_id, related_permit_id, title, message, type)
                VALUES (?, ?, ?, 'Permit ready for pickup', 'Your business permit is ready for pickup at the LGU office. Please bring your valid ID and the permit reference when you collect it.', 'success')");
            $notification_stmt->bind_param("iii", $permit["applicant_user_id"], $permit["application_id"], $permit_id);
            $notification_stmt->execute();
            $notification_stmt->close();
        }

        $permit["permit_number"] = $permit_number;
        $permit["issue_date"] = $issue_date;
        $permit["expiry_date"] = $expiry_date;
        $permit["status"] = $status;
        $permit["print_title"] = $print_title;
        $permit["print_subtitle"] = $print_subtitle;
        $permit["print_intro"] = $print_intro;
        $permit["print_office_name"] = $print_office_name;
        $permit["print_footer"] = $print_footer;
        $success_message = "Permit updated successfully.";
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Business Permit | BIZEASE</title>
    <link rel="stylesheet" href="style.css?v=20260928">
</head>
<body class="admin-review-page">
<div class="container review-layout">
    <section class="review-hero">
        <div><p class="eyebrow">ADMIN PERMIT EDITOR</p><h1>Edit permit details</h1><p>Update the permit information and preview the original permit design.</p></div>
        <div class="review-code"><?= htmlspecialchars($permit["application_number"]) ?></div>
    </section>
    <nav style="display:flex; flex-wrap:wrap; gap:16px; margin:18px 0;">
        <a href="print_permit.php?id=<?= (int) $permit_id ?>" target="_blank" rel="noopener">Preview original permit design</a>
        <a href="admin_permits.php">← Back to issued permits</a>
    </nav>

    <?php if ($success_message !== ""): ?><p class="message" role="status"><?= htmlspecialchars($success_message) ?></p><?php endif; ?>
    <?php if ($error_message !== ""): ?><p class="message" role="alert"><?= htmlspecialchars($error_message) ?></p><?php endif; ?>

    <p><strong>Business:</strong> <?= htmlspecialchars($permit["business_name"]) ?></p>
    <p><strong>Owner:</strong> <?= htmlspecialchars($permit["owner_name"] ?: "Not provided") ?></p>
    <p><strong>Application type:</strong> <?= htmlspecialchars($permit["application_type"]) ?></p>

    <form method="POST">
        <label>Permit Number</label>
        <input type="text" name="permit_number" value="<?= htmlspecialchars($permit["permit_number"]) ?>" required>

        <label>Issue Date</label>
        <input type="date" name="issue_date" value="<?= htmlspecialchars($permit["issue_date"]) ?>" required>

        <label>Expiry Date</label>
        <input type="date" name="expiry_date" value="<?= htmlspecialchars($permit["expiry_date"]) ?>" required>

        <label>Permit Status</label>
        <select name="status" required>
            <option value="active" <?= $permit["status"] === "active" ? "selected" : "" ?>>Active</option>
            <option value="ready_for_pickup" <?= $permit["status"] === "ready_for_pickup" ? "selected" : "" ?>>Ready for pickup</option>
        </select>

        <label>Permit Title</label>
        <input type="text" name="print_title" value="<?= htmlspecialchars($permit["print_title"] ?? "Business Permit") ?>" required>

        <label>Permit Subtitle</label>
        <input type="text" name="print_subtitle" value="<?= htmlspecialchars($permit["print_subtitle"] ?? "Permission to operate a business within Isabela") ?>">

        <label>Permit Wording</label>
        <textarea name="print_intro" rows="4"><?= htmlspecialchars($permit["print_intro"] ?? "This permit is issued to {{business_name}} under the ownership of {{owner_name}}, subject to applicable local requirements.") ?></textarea>

        <label>Official Office Name</label>
        <input type="text" name="print_office_name" value="<?= htmlspecialchars($permit["print_office_name"] ?? "BIZEASE Isabela") ?>">

        <label>Footer Text</label>
        <input type="text" name="print_footer" value="<?= htmlspecialchars($permit["print_footer"] ?? "BIZEASE ISABELA • BUSINESS PERMIT") ?>">

        <br><br>
        <button type="submit">Save permit details</button>
    </form>

</div>
</body>
</html>
