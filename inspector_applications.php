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

$stmt = $conn->prepare("

    SELECT

        permit_applications.id,
        permit_applications.application_number,
        permit_applications.application_type,
        permit_applications.application_date,
        permit_applications.status,

        businesses.business_name,
        businesses.owner_name,
        businesses.business_type,
        businesses.business_address

    FROM permit_applications

    INNER JOIN businesses
        ON permit_applications.business_id = businesses.id

    WHERE permit_applications.status IN ('for_inspection', 'for_reinspection')

    ORDER BY permit_applications.application_date ASC

");

$stmt->execute();

$result = $stmt->get_result();
$inspection_error_message = (string) ($_SESSION["inspection_error_message"] ?? "");
unset($_SESSION["inspection_error_message"]);

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Applications for Inspection - BIZEASE</title>

    <link rel="stylesheet"
          href="style.css?v=20260926">
    <style>
        body.inspector-queue-page { margin:0; background:linear-gradient(145deg,#edf4eb,#f7faf7 55%,#edf4ef); }
        .inspector-queue-shell { width:min(100%,1200px); margin:0 auto; padding:24px 18px 40px; }
        .inspector-topbar { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:18px 24px; margin-bottom:22px; border:1px solid rgba(49,70,33,.12); border-radius:16px; background:linear-gradient(135deg,#355d2a,#4d7331 55%,#668442); box-shadow:0 14px 28px rgba(49,70,33,.12); }
        .back-link { display:inline-flex; align-items:center; justify-content:center; min-height:38px; padding:0 14px; border:1px solid rgba(255,255,255,.35); border-radius:9px; color:#fff; background:rgba(255,255,255,.08); font-size:12px; font-weight:800; text-decoration:none; }
        .back-link:hover { background:rgba(255,255,255,.16); color:#fff; text-decoration:none; }
        .inspector-topbar-title { color:#edf5dd; font-size:11px; font-weight:800; letter-spacing:.12em; text-transform:uppercase; }
        .inspection-header { padding:26px 24px 28px; margin-bottom:18px; border:1px solid rgba(49,70,33,.12); border-radius:16px; background:linear-gradient(135deg,#355d2a,#4d7331 55%,#668442); color:#fff; box-shadow:0 14px 28px rgba(49,70,33,.12); }
        .inspection-header .eyebrow { margin:0 0 10px; color:#edf5dd; font-size:11px; font-weight:800; letter-spacing:.12em; text-transform:uppercase; }
        .inspection-header h1 { margin:0; color:#fff; font-size:clamp(30px,4vw,46px); letter-spacing:-.04em; }
        .inspection-header p:not(.eyebrow) { max-width:650px; margin:12px 0 0; color:#edf5dd; font-size:14px; line-height:1.6; }
        .inspection-queue-table-wrap { overflow-x:auto; border:1px solid #dce7d2; border-radius:12px; background:#fff; box-shadow:0 8px 22px rgba(49,70,33,.06); }
        .inspection-queue-table { width:100%; min-width:900px; border-collapse:collapse; text-align:left; }
        .inspection-queue-table th { padding:14px 16px; color:#435d2a; border-bottom:1px solid #dce7d2; background:#f0f7e9; font-size:11px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; white-space:nowrap; }
        .inspection-queue-table td { padding:15px 16px; color:#43504a; border-bottom:1px solid #e8eee4; font-size:13px; vertical-align:middle; }
        .inspection-queue-table tbody tr:last-child td { border-bottom:0; }
        .inspection-queue-table tbody tr:hover { background:#fafcf8; }
        .inspection-queue-table .application-number { color:#263a28; font-weight:750; white-space:nowrap; }
        .inspection-queue-table .application-status { display:inline-flex; padding:6px 9px; border-radius:20px; color:#66500c; background:#fff4c9; font-size:10px; font-weight:800; white-space:nowrap; }
        .inspection-queue-table .inspection-action { display:inline-flex; justify-content:center; padding:8px 10px; border:1px solid #cbd9c0; border-radius:8px; color:#435d2a; background:#f0f7e9; font-size:12px; font-weight:700; text-decoration:none; white-space:nowrap; }
        .inspection-queue-table .inspection-action:hover { border-color:#435d2a; color:#fff; background:#526d31; }
        @media (max-width:760px) { .inspector-topbar { flex-direction:column; align-items:flex-start; } .inspection-header { padding:22px 18px 24px; } .inspection-queue-table-wrap { margin-inline:-4px; } }
    </style>

</head>

<body class="inspector-queue-page">

<div class="inspector-queue-shell">
    <div class="inspector-topbar">
        <a class="back-link" href="inspector_dashboard.php">Back to Dashboard</a>
        <div class="inspector-topbar-title">Field Inspection Queue</div>
    </div>

    <header class="inspection-header">
        <p class="eyebrow">FIELD INSPECTION QUEUE</p>
        <h1>Applications for inspection</h1>
        <p>Open scheduled site visits, document findings, and record each compliance result.</p>
    </header>

    <?php if ($inspection_error_message !== ""): ?>
        <p class="message" role="alert"><?= htmlspecialchars($inspection_error_message) ?></p>
    <?php endif; ?>

    <?php if ($result->num_rows === 0): ?>

        <p>
            No applications are currently waiting
            for inspection.
        </p>

    <?php else: ?>

        <div class="inspection-queue-table-wrap">
            <table class="inspection-queue-table">
                <thead>
                    <tr>
                        <th scope="col">Application</th>
                        <th scope="col">Business</th>
                        <th scope="col">Owner</th>
                        <th scope="col">Business type</th>
                        <th scope="col">Address</th>
                        <th scope="col">Status</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($application = $result->fetch_assoc()): ?>
                        <tr>
                            <td class="application-number"><?= htmlspecialchars($application["application_number"]) ?></td>
                            <td><?= htmlspecialchars($application["business_name"]) ?></td>
                            <td><?= htmlspecialchars($application["owner_name"] ?: "Not provided") ?></td>
                            <td><?= htmlspecialchars($application["business_type"]) ?></td>
                            <td><?= htmlspecialchars($application["business_address"]) ?></td>
                            <td><span class="application-status"><?= htmlspecialchars(strtoupper(str_replace("_", " ", $application["status"]))) ?></span></td>
                            <td><a class="inspection-action" href="conduct_inspection.php?id=<?= (int) $application["id"] ?>">🔍 Conduct / Reinspect</a></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

</div>

</body>

</html>

<?php

$stmt->close();

?>
