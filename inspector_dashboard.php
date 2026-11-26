<?php

session_start();

require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if ($_SESSION["role"] !== "inspector") {
    die("Access denied. Inspector account required.");
}

$inspection_success_message = (string) ($_SESSION["inspection_success_message"] ?? "");
unset($_SESSION["inspection_success_message"]);

$queue_stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'for_inspection'), 0) AS for_inspection,
        COALESCE(SUM(status = 'for_reinspection'), 0) AS for_reinspection
    FROM permit_applications
    WHERE status IN ('for_inspection', 'for_reinspection')
");
$queue_stmt->execute();
$queue_summary = $queue_stmt->get_result()->fetch_assoc();
$queue_stmt->close();

$inspector_id = (int) $_SESSION["user_id"];
$history_date = trim((string) ($_GET["inspection_date"] ?? ""));
$history_date_error = "";
$valid_history_date = false;
if ($history_date !== "") {
    $parsed_history_date = DateTimeImmutable::createFromFormat("!Y-m-d", $history_date);
    $valid_history_date = $parsed_history_date !== false
        && $parsed_history_date->format("Y-m-d") === $history_date;
    if (!$valid_history_date) {
        $history_date_error = "Choose a valid inspection date.";
        $history_date = "";
    }
}

$history_sql = "
    SELECT
        i.inspection_date,
        i.compliance_status,
        i.findings,
        i.remarks,
        pa.application_number,
        pa.status AS application_status,
        b.business_name
    FROM inspections i
    INNER JOIN permit_applications pa ON pa.id = i.application_id
    INNER JOIN businesses b ON b.id = pa.business_id
    WHERE i.inspector_id = ?
";
if ($valid_history_date) {
    $history_sql .= " AND i.inspection_date = ? ORDER BY i.id DESC";
} else {
    $history_sql .= " ORDER BY i.id DESC LIMIT 50";
}
$history_stmt = $conn->prepare($history_sql);
if ($valid_history_date) {
    $history_stmt->bind_param("is", $inspector_id, $history_date);
} else {
    $history_stmt->bind_param("i", $inspector_id);
}
$history_stmt->execute();
$inspection_history = $history_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$history_stmt->close();
$history_statuses = array_values(array_unique(array_map(
    static fn($record) => (string) $record["application_status"],
    $inspection_history
)));
sort($history_statuses);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Inspector Dashboard - BIZEASE</title>

    <link rel="stylesheet" href="style.css?v=20261003">
    <style>
        .inspection-history { margin-top:30px; padding:22px; }
        .inspection-history-heading { margin-bottom:0; }
        .inspection-history-heading h2 { margin:0 0 8px; color:#263a28; font-size:21px; }
        .inspection-history-heading p { margin:0 0 16px; color:#607168; font-size:13px; }
        .inspection-history-controls { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:14px; }
        .inspection-history-date-form { display:flex; align-items:center; gap:8px; }
        .inspection-history-date-filter,
        .inspection-history-status-filter { box-sizing:border-box; min-height:42px; margin:0; padding:0 12px; border:1px solid #cbd9c0; border-radius:8px; color:#263a28; background:#fff; font:inherit; }
        .inspection-history-date-filter { width:190px; color-scheme:light; cursor:pointer; }
        .inspection-history-date-submit { min-height:38px; padding:0 12px; border:1px solid #526d31; border-radius:7px; color:#fff; background:#526d31; cursor:pointer; font:700 12px 'DM Sans',sans-serif; }
        .inspection-history-date-clear { display:inline-flex; align-items:center; }
        .inspection-history-error { flex:1 0 100%; margin:0; color:#a12d27; font-size:12px; }
        .inspection-history-status-filter { width:min(100%,230px); cursor:pointer; }
        .inspection-history-wrap { max-height:360px; overflow:auto; border:1px solid #dce7d2; border-radius:12px; background:#fff; }
        .inspection-history-table { width:100%; min-width:1050px; border-collapse:separate; border-spacing:0; text-align:left; }
        .inspection-history-table th { position:sticky; top:0; z-index:1; padding:12px; border-bottom:1px solid #dce7d2; color:#435d2a; background:#f0f7e9; font-size:10px; font-weight:800; letter-spacing:.05em; text-transform:uppercase; white-space:nowrap; }
        .inspection-history-table td { padding:12px; border-bottom:1px solid #e8eee4; color:#43504a; font-size:12px; vertical-align:middle; }
        .inspection-history-table tbody tr:last-child td { border-bottom:0; }
        .inspection-history-table tbody tr:hover { background:#fafcf8; }
        .inspection-history-table .history-application { color:#263a28; font-weight:750; }
        .inspection-history-table .history-status { display:inline-flex; padding:5px 8px; border-radius:16px; color:#66500c; background:#fff4c9; font-size:10px; font-weight:800; white-space:nowrap; }
        .inspection-history-empty { margin:0; padding:16px; border:1px solid #dce7d2; border-radius:10px; color:#607168; background:#fff; font-size:13px; }
        @media(max-width:760px) { .inspection-history { padding:16px; } .inspection-history-controls,.inspection-history-date-form { align-items:stretch; flex-direction:column; } .inspection-history-date-filter,.inspection-history-status-filter,.inspection-history-date-submit { width:100%; max-width:none; } }
    </style>

</head>

<body class="role-dashboard inspector-role">
<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="inspector_dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>Isabela permit operations</small></span></a>
        <div class="topbar-user"><span class="status-dot"></span><span><?= htmlspecialchars($_SESSION["full_name"]) ?></span><a class="button button-ghost" href="logout.php">Log out</a></div>
    </header>

    <main class="dashboard-main">
        <section class="hero-row role-hero">
            <div>
                <p class="eyebrow">FIELD INSPECTION DESK</p>
                <h1>Your inspection desk</h1>
                <p class="lede">Welcome back, <?= htmlspecialchars($_SESSION["full_name"]) ?>. Record site findings and verify businesses ready for inspection.</p>
            </div>
            <span class="role-chip">INSPECTOR</span>
        </section>

        <?php if ($inspection_success_message !== ""): ?>
            <p class="message" role="status"><?= htmlspecialchars($inspection_success_message) ?></p>
        <?php endif; ?>

        <section class="metric-grid role-metrics" aria-label="Inspection queue summary">
            <article class="metric-card accent"><span>Open visits</span><strong><?= (int) $queue_summary["total"] ?></strong><small>Applications awaiting inspection</small></article>
            <article class="metric-card"><span>First inspections</span><strong><?= (int) $queue_summary["for_inspection"] ?></strong><small>Ready for an initial visit</small></article>
            <article class="metric-card"><span>Reinspections</span><strong><?= (int) $queue_summary["for_reinspection"] ?></strong><small>Returned for another compliance check</small></article>
        </section>

        <section class="panel role-action-panel">
            <div>
                <p class="eyebrow">NEXT STEP</p>
                <h2>Open the inspection queue</h2>
                <p><?= (int) $queue_summary["total"] > 0 ? "Applications are ordered oldest first to help prioritize outstanding visits." : "There are no applications waiting for inspection right now." ?></p>
            </div>
            <a class="role-queue-link" href="inspector_applications.php">Open inspection queue <span aria-hidden="true">→</span></a>
        </section>

        <section class="panel inspection-history" aria-labelledby="inspection-history-title">
            <div class="inspection-history-heading">
                <h2 id="inspection-history-title">Inspection history</h2>
                <p><?= $valid_history_date ? "Saved inspection reports for " . htmlspecialchars(date("F j, Y", strtotime($history_date))) . ", newest first." : "Your latest 50 saved inspection reports, newest first. Choose a date to view older inspections." ?></p>
            </div>
            <div class="inspection-history-controls">
                <form class="inspection-history-date-form" method="get" action="inspector_dashboard.php">
                    <input class="inspection-history-date-filter" id="inspection-history-date" name="inspection_date" type="date" aria-label="Find inspections by date" value="<?= htmlspecialchars($history_date, ENT_QUOTES, "UTF-8") ?>">
                    <button class="inspection-history-date-submit" type="submit">View date</button>
                    <?php if ($valid_history_date): ?>
                        <a class="inspection-history-date-clear" href="inspector_dashboard.php">Latest 50</a>
                    <?php endif; ?>
                    <?php if ($history_date_error !== ""): ?>
                        <p class="inspection-history-error" role="alert"><?= htmlspecialchars($history_date_error) ?></p>
                    <?php endif; ?>
                </form>
                <?php if ($inspection_history !== []): ?>
                    <select class="inspection-history-status-filter" id="inspection-history-status" aria-label="Filter inspection history by application status">
                        <option value="">All application statuses</option>
                        <?php foreach ($history_statuses as $status): ?>
                            <option value="<?= htmlspecialchars($status, ENT_QUOTES, "UTF-8") ?>"><?= htmlspecialchars(strtoupper(str_replace("_", " ", $status))) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <?php if ($inspection_history === []): ?>
                <p class="inspection-history-empty"><?= $valid_history_date ? "No inspection reports were saved on this date." : "No inspection reports have been saved yet." ?></p>
            <?php else: ?>
                <div class="inspection-history-wrap" role="region" aria-label="Scrollable inspection history" tabindex="0">
                    <table class="inspection-history-table">
                        <thead>
                            <tr>
                                <th scope="col">Inspection date</th>
                                <th scope="col">Application</th>
                                <th scope="col">Business</th>
                                <th scope="col">Inspection result</th>
                                <th scope="col">Application status</th>
                                <th scope="col">Findings</th>
                                <th scope="col">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inspection_history as $record): ?>
                                <tr data-application-status="<?= htmlspecialchars((string) $record["application_status"], ENT_QUOTES, "UTF-8") ?>">
                                    <td><?= htmlspecialchars(date("M j, Y", strtotime((string) $record["inspection_date"]))) ?></td>
                                    <td class="history-application"><?= htmlspecialchars($record["application_number"]) ?></td>
                                    <td><?= htmlspecialchars($record["business_name"]) ?></td>
                                    <td><?= htmlspecialchars(strtoupper(str_replace("_", " ", (string) $record["compliance_status"]))) ?></td>
                                    <td><span class="history-status"><?= htmlspecialchars(strtoupper(str_replace("_", " ", (string) $record["application_status"]))) ?></span></td>
                                    <td><?= nl2br(htmlspecialchars($record["findings"] ?: "—")) ?></td>
                                    <td><?= nl2br(htmlspecialchars($record["remarks"] ?: "—")) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</div>

<script>
    const historyStatusFilter = document.getElementById("inspection-history-status");
    historyStatusFilter?.addEventListener("change", () => {
        const selectedStatus = historyStatusFilter.value;
        document.querySelectorAll(".inspection-history-table tbody tr").forEach((row) => {
            row.hidden = selectedStatus !== "" && row.dataset.applicationStatus !== selectedStatus;
        });
    });
</script>

</body>

</html>
