<?php

session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    die("Access denied. Administrator account required.");
}

$report_date = (string) ($_GET["date"] ?? date("Y-m-d"));
$date_parts = explode("-", $report_date);
if (count($date_parts) !== 3
    || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $report_date)
    || !checkdate((int) ($date_parts[1] ?? 0), (int) ($date_parts[2] ?? 0), (int) ($date_parts[0] ?? 0))) {
    $report_date = date("Y-m-d");
}
$next_date = (new DateTimeImmutable($report_date))->modify("+1 day")->format("Y-m-d");
$start_timestamp = $report_date . " 00:00:00";
$end_timestamp = $next_date . " 00:00:00";

$assessment_stmt = $conn->prepare("
    SELECT
        a.created_at AS reported_at,
        a.total_amount,
        a.remarks,
        pa.application_number,
        pa.application_type,
        b.business_name,
        b.owner_name,
        u.full_name AS assessor_name
    FROM assessments a
    INNER JOIN permit_applications pa ON pa.id = a.application_id
    INNER JOIN businesses b ON b.id = pa.business_id
    INNER JOIN users u ON u.id = a.assessor_id
    WHERE a.created_at >= ? AND a.created_at < ?
    ORDER BY a.created_at, a.id
");
$assessment_stmt->bind_param("ss", $start_timestamp, $end_timestamp);
$assessment_stmt->execute();
$assessment_records = $assessment_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$assessment_stmt->close();

$inspection_stmt = $conn->prepare("
    SELECT
        i.inspection_date,
        i.compliance_status,
        i.findings,
        i.remarks,
        pa.application_number,
        pa.application_type,
        b.business_name,
        b.owner_name,
        u.full_name AS inspector_name
    FROM inspections i
    INNER JOIN permit_applications pa ON pa.id = i.application_id
    INNER JOIN businesses b ON b.id = pa.business_id
    INNER JOIN users u ON u.id = i.inspector_id
    WHERE i.inspection_date = ?
    ORDER BY i.id
");
$inspection_stmt->bind_param("s", $report_date);
$inspection_stmt->execute();
$inspection_records = $inspection_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$inspection_stmt->close();

$assessment_total = array_sum(array_map(static fn($record) => (float) $record["total_amount"], $assessment_records));
$passed_inspections = count(array_filter($inspection_records, static fn($record) => strtolower((string) $record["compliance_status"]) === "passed"));
$followup_inspections = count(array_filter($inspection_records, static fn($record) => in_array(strtolower((string) $record["compliance_status"]), ["failed", "for_reinspection"], true)));
$display_date = (new DateTimeImmutable($report_date))->format("F j, Y");

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Staff Reports | BIZEASE</title>
    <link rel="stylesheet" href="style.css?v=20261003">
    <style>
        .daily-report-page { background:#f4f7f3; }
        .daily-report-main { width:min(1240px,calc(100% - 40px)); margin:0 auto; padding:40px 0 64px; }
        .daily-report-heading { display:flex; align-items:flex-end; justify-content:space-between; gap:20px; margin-bottom:24px; }
        .daily-report-heading h1 { margin:0; font-size:clamp(30px,4vw,42px); }
        .daily-report-heading p:not(.eyebrow) { margin:9px 0 0; color:#607168; }
        .daily-report-actions { display:flex; flex-wrap:wrap; gap:9px; }
        .daily-report-actions button,.daily-report-actions a { min-height:42px; padding:0 14px; border:1px solid #cbd9c0; border-radius:8px; color:#435d2a; background:#fff; cursor:pointer; font:700 12px 'DM Sans',sans-serif; }
        .daily-report-actions button { border-color:#526d31; color:#fff; background:#526d31; }
        .daily-report-actions button:hover { background:#435d2a; }
        .daily-report-actions a { display:inline-flex; align-items:center; text-decoration:none; }
        .daily-report-filter { display:flex; align-items:flex-end; gap:10px; margin:0 0 22px; padding:16px; border:1px solid #dce7e2; background:#fff; }
        .daily-report-filter label { display:grid; gap:6px; color:#43504a; font-size:12px; font-weight:700; }
        .daily-report-filter input { width:auto; min-width:180px; min-height:42px; margin:0; }
        .daily-report-metrics { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:12px; margin-bottom:24px; }
        .daily-report-metric { min-height:112px; padding:18px; border:1px solid #dce7e2; background:#fff; }
        .daily-report-metric span,.daily-report-metric small { display:block; color:#607168; font-size:11px; }
        .daily-report-metric strong { display:block; margin:9px 0 3px; color:#20372d; font:700 27px 'Space Grotesk',sans-serif; }
        .daily-report-section { margin:0 0 22px; padding:20px; border:1px solid #dce7e2; background:#fff; }
        .daily-report-section-heading { display:flex; align-items:flex-end; justify-content:space-between; gap:16px; margin-bottom:14px; }
        .daily-report-section h2 { margin:0; color:#20372d; font-size:20px; }
        .daily-report-section-heading p { margin:5px 0 0; color:#607168; font-size:12px; }
        .daily-report-table-wrap { overflow-x:auto; }
        .daily-report-table { width:100%; border-collapse:collapse; text-align:left; }
        .daily-report-table th { padding:11px 12px; color:#435d2a; border-bottom:1px solid #d9e7cf; background:#f0f7e9; font-size:10px; letter-spacing:.04em; text-transform:uppercase; }
        .daily-report-table td { padding:11px 12px; color:#43504a; border-bottom:1px solid #e8eee4; font-size:12px; line-height:1.5; vertical-align:top; }
        .daily-report-table tbody tr:last-child td { border-bottom:0; }
        .daily-report-table .report-application { color:#20372d; font-weight:800; white-space:nowrap; }
        .report-outcome { display:inline-flex; padding:5px 8px; color:#40542b; background:#edf4df; font-size:10px; font-weight:800; text-transform:uppercase; white-space:nowrap; }
        .report-outcome.is-followup { color:#74480c; background:#fff0d2; }
        .daily-report-empty { margin:0; padding:20px; color:#607168; border:1px dashed #cbd9c0; background:#fafcf8; font-size:13px; text-align:center; }
        .daily-report-note { margin:10px 0 0; color:#718078; font-size:11px; }
        @media(max-width:900px) { .daily-report-metrics { grid-template-columns:repeat(3,minmax(0,1fr)); } }
        @media(max-width:640px) { .daily-report-main { width:min(100% - 28px,620px); padding-top:30px; }.daily-report-heading { align-items:flex-start; flex-direction:column; }.daily-report-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); }.daily-report-filter { align-items:stretch; flex-direction:column; }.daily-report-filter label,.daily-report-filter input,.daily-report-filter button { width:100%; }.daily-report-section { padding:15px; } }
        @media print {
            @page { size:A4 landscape; margin:12mm; }
            body.daily-report-page,.daily-report-page .app-shell { background:#fff !important; color:#202a24; }
            .daily-report-page .topbar,.report-screen-only,.daily-report-filter { display:none !important; }
            .daily-report-main { width:100%; margin:0; padding:0; }
            .daily-report-heading { margin:0 0 12px; padding-bottom:10px; border-bottom:2px solid #526d31; }
            .daily-report-heading h1 { font-size:23px; }
            .daily-report-heading p:not(.eyebrow) { margin-top:4px; }
            .daily-report-metrics { grid-template-columns:repeat(5,minmax(0,1fr)); gap:8px; margin-bottom:14px; }
            .daily-report-metric { min-height:0; padding:9px 11px; border-color:#dce3dc; border-top:2px solid #526d31; }
            .daily-report-metric strong { margin:5px 0 2px; font-size:17px; }
            .daily-report-section { margin:0 0 12px; padding:0; border:0; break-inside:auto; box-shadow:none; }
            .daily-report-section-heading { margin:0 0 7px; break-after:avoid; }
            .daily-report-section h2 { font-size:16px; }
            .daily-report-table-wrap { overflow:visible; }
            .daily-report-table { font-size:9px; }
            .daily-report-table thead { display:table-header-group; }
            .daily-report-table tr { break-inside:avoid; }
            .daily-report-table th,.daily-report-table td { padding:6px; font-size:9px; }
            .daily-report-table th { background:#edf2e8 !important; color:#35472d; }
            .daily-report-empty { padding:9px; }
            .daily-report-note { margin-top:8px; padding-top:6px; border-top:1px solid #dce3dc; }
            a { color:inherit; text-decoration:none; }
            * { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
        }
    </style>
</head>
<body class="daily-report-page">
<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>Isabela permit operations</small></span></a>
        <div class="topbar-user"><span class="status-dot"></span><?= htmlspecialchars($_SESSION["full_name"]) ?><a class="button button-ghost" href="dashboard.php">Dashboard</a><a class="button button-ghost" href="logout.php">Log out</a></div>
    </header>
    <main class="daily-report-main">
        <section class="daily-report-heading">
            <div><p class="eyebrow">ADMINISTRATION / DAILY OPERATIONS</p><h1>Assessor &amp; Inspector Daily Report</h1><p>Staff activity recorded for <?= htmlspecialchars($display_date) ?>.</p></div>
            <div class="daily-report-actions report-screen-only"><button type="button" onclick="window.print()">Print / Save PDF</button></div>
        </section>

        <form class="daily-report-filter report-screen-only" method="get">
            <label for="report-date">Report date<input id="report-date" name="date" type="date" value="<?= htmlspecialchars($report_date) ?>" required></label>
            <button class="button button-primary" type="submit">View report</button>
        </form>

        <section class="daily-report-metrics" aria-label="Daily report summary">
            <article class="daily-report-metric"><span>Assessments</span><strong><?= count($assessment_records) ?></strong><small>Saved by assessors</small></article>
            <article class="daily-report-metric"><span>Site inspections</span><strong><?= count($inspection_records) ?></strong><small>Recorded for this date</small></article>
            <article class="daily-report-metric"><span>Passed inspections</span><strong><?= $passed_inspections ?></strong><small>Outcome marked passed</small></article>
            <article class="daily-report-metric"><span>Follow-up required</span><strong><?= $followup_inspections ?></strong><small>Failed or for reinspection</small></article>
            <article class="daily-report-metric"><span>Total assessed</span><strong>₱<?= number_format($assessment_total, 2) ?></strong><small>Assessed fees, not payments</small></article>
        </section>

        <section class="daily-report-section" aria-labelledby="assessment-report-title">
            <div class="daily-report-section-heading"><div><h2 id="assessment-report-title">Assessor reports</h2><p>Assessment records created on <?= htmlspecialchars($display_date) ?>.</p></div></div>
            <?php if ($assessment_records === []): ?>
                <p class="daily-report-empty">No assessment reports were recorded on this date.</p>
            <?php else: ?>
                <div class="daily-report-table-wrap">
                    <table class="daily-report-table">
                        <thead><tr><th>Time</th><th>Application</th><th>Business / owner</th><th>Assessor</th><th>Fees assessed</th><th>Remarks</th></tr></thead>
                        <tbody>
                            <?php foreach ($assessment_records as $record): ?>
                                <tr>
                                    <td><?= htmlspecialchars(date("g:i A", strtotime($record["reported_at"]))) ?></td>
                                    <td class="report-application"><?= htmlspecialchars($record["application_number"]) ?><br><span><?= htmlspecialchars(ucfirst($record["application_type"])) ?></span></td>
                                    <td><?= htmlspecialchars($record["business_name"]) ?><br><span><?= htmlspecialchars($record["owner_name"] ?: "Owner not provided") ?></span></td>
                                    <td><?= htmlspecialchars($record["assessor_name"]) ?></td>
                                    <td>PHP <?= number_format((float) $record["total_amount"], 2) ?></td>
                                    <td><?= $record["remarks"] !== "" ? nl2br(htmlspecialchars($record["remarks"])) : "—" ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="daily-report-section" aria-labelledby="inspection-report-title">
            <div class="daily-report-section-heading"><div><h2 id="inspection-report-title">Inspector reports</h2><p>Inspection visits dated <?= htmlspecialchars($display_date) ?>.</p></div></div>
            <?php if ($inspection_records === []): ?>
                <p class="daily-report-empty">No inspection reports were recorded on this date.</p>
            <?php else: ?>
                <div class="daily-report-table-wrap">
                    <table class="daily-report-table">
                        <thead><tr><th>Application</th><th>Business / owner</th><th>Inspector</th><th>Outcome</th><th>Findings</th><th>Remarks</th></tr></thead>
                        <tbody>
                            <?php foreach ($inspection_records as $record): ?>
                                <?php $outcome = strtolower((string) $record["compliance_status"]); ?>
                                <tr>
                                    <td class="report-application"><?= htmlspecialchars($record["application_number"]) ?><br><span><?= htmlspecialchars(ucfirst($record["application_type"])) ?></span></td>
                                    <td><?= htmlspecialchars($record["business_name"]) ?><br><span><?= htmlspecialchars($record["owner_name"] ?: "Owner not provided") ?></span></td>
                                    <td><?= htmlspecialchars($record["inspector_name"]) ?></td>
                                    <td><span class="report-outcome<?= in_array($outcome, ["failed", "for_reinspection"], true) ? " is-followup" : "" ?>"><?= htmlspecialchars(str_replace("_", " ", $outcome)) ?></span></td>
                                    <td><?= nl2br(htmlspecialchars($record["findings"])) ?></td>
                                    <td><?= $record["remarks"] !== "" ? nl2br(htmlspecialchars($record["remarks"])) : "—" ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <p class="daily-report-note">Assessment totals are reported amounts only. This report does not indicate that fees were paid.</p>
    </main>
</div>
</body>
</html>
