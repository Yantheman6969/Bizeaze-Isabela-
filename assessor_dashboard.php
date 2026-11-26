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

    die("Access denied. Assessor account required.");

}

$queue_stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'submitted'), 0) AS submitted,
        COALESCE(SUM(status = 'under_review'), 0) AS under_review,
        COALESCE(SUM(status = 'for_assessment'), 0) AS for_assessment
    FROM permit_applications
    WHERE status IN ('submitted', 'under_review', 'for_assessment')
");
$queue_stmt->execute();
$queue_summary = $queue_stmt->get_result()->fetch_assoc();
$queue_stmt->close();

$assessor_id = (int) $_SESSION["user_id"];
$assessment_date = trim((string) ($_GET["assessment_date"] ?? ""));
$assessment_date_error = "";
$valid_assessment_date = false;
if ($assessment_date !== "") {
    $parsed_assessment_date = DateTimeImmutable::createFromFormat("!Y-m-d", $assessment_date);
    $valid_assessment_date = $parsed_assessment_date !== false
        && $parsed_assessment_date->format("Y-m-d") === $assessment_date;
    if (!$valid_assessment_date) {
        $assessment_date_error = "Choose a valid assessment date.";
        $assessment_date = "";
    }
}

$assessment_history_sql = "
    SELECT
        a.id AS assessment_id,
        a.application_id,
        a.total_amount,
        a.created_at,
        pa.application_number,
        pa.status AS application_status,
        b.business_name,
        b.owner_name
    FROM assessments a
    INNER JOIN permit_applications pa ON pa.id = a.application_id
    INNER JOIN businesses b ON b.id = pa.business_id
    WHERE a.assessor_id = ?
";
if ($valid_assessment_date) {
    $assessment_history_sql .= " AND DATE(a.created_at) = ? ORDER BY a.created_at DESC";
} else {
    $assessment_history_sql .= " ORDER BY a.created_at DESC LIMIT 50";
}
$assessment_history_stmt = $conn->prepare($assessment_history_sql);
if ($valid_assessment_date) {
    $assessment_history_stmt->bind_param("is", $assessor_id, $assessment_date);
} else {
    $assessment_history_stmt->bind_param("i", $assessor_id);
}
$assessment_history_stmt->execute();
$assessment_records = $assessment_history_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$assessment_status_options = [
    "submitted" => "Submitted",
    "under_review" => "Under review",
    "for_assessment" => "For assessment",
    "needs_correction" => "Needs correction",
    "for_inspection" => "For inspection",
    "for_reinspection" => "For reinspection",
    "approved" => "Approved",
    "rejected" => "Rejected",
];

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Assessor Dashboard - BIZEASE
    </title>

    <link rel="stylesheet" href="style.css?v=20261003">
    <style>
        .dashboard-assessment-history { margin-top:30px; padding:22px; }
        .dashboard-assessment-history h2 { margin:0 0 8px; color:#263a28; font-size:21px; }
        .dashboard-assessment-history-intro { margin:0 0 16px; color:#607168; font-size:13px; }
        .dashboard-assessment-history-controls { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:14px; }
        .dashboard-assessment-history-controls input,
        .dashboard-assessment-history-controls select { box-sizing:border-box; min-height:42px; margin:0; padding:0 12px; border:1px solid #cbd9c0; border-radius:8px; color:#263a28; background:#fff; font:inherit; }
        .dashboard-assessment-history-controls input[type="search"] { flex:1 1 260px; min-width:200px; }
        .dashboard-assessment-history-controls input[type="date"] { width:190px; }
        .dashboard-assessment-history-controls select { width:min(100%,230px); cursor:pointer; }
        .dashboard-assessment-history-date-form { display:flex; align-items:center; gap:8px; }
        .dashboard-assessment-history-date-form button { min-height:38px; padding:0 12px; border:1px solid #526d31; border-radius:7px; color:#fff; background:#526d31; cursor:pointer; font:700 12px 'DM Sans',sans-serif; }
        .dashboard-assessment-history-table-wrap { max-height:360px; overflow:auto; border:1px solid #dce7d2; border-radius:12px; background:#fff; }
        .dashboard-assessment-history-table { width:100%; min-width:920px; border-collapse:separate; border-spacing:0; text-align:left; }
        .dashboard-assessment-history-table th { position:sticky; top:0; z-index:1; padding:12px; border-bottom:1px solid #dce7d2; color:#435d2a; background:#f0f7e9; font-size:10px; font-weight:800; letter-spacing:.05em; text-transform:uppercase; white-space:nowrap; }
        .dashboard-assessment-history-table td { padding:12px; border-bottom:1px solid #e8eee4; color:#43504a; font-size:12px; vertical-align:middle; }
        .dashboard-assessment-history-table tbody tr:last-child td { border-bottom:0; }
        .dashboard-assessment-history-table tbody tr:hover { background:#fafcf8; }
        .dashboard-assessment-history-table .history-application { color:#263a28; font-weight:750; }
        .dashboard-assessment-history-table .history-status { display:inline-flex; padding:5px 8px; border-radius:16px; color:#66500c; background:#fff4c9; font-size:10px; font-weight:800; white-space:nowrap; }
        .dashboard-assessment-history-table .history-receipt { display:inline-flex; padding:7px 10px; border:1px solid #526d31; border-radius:7px; color:#fff; background:#526d31; font-size:11px; font-weight:700; white-space:nowrap; }
        .dashboard-assessment-history-empty { margin:0; padding:16px; border:1px solid #dce7d2; border-radius:10px; color:#607168; background:#fff; font-size:13px; }
        @media(max-width:760px) { .dashboard-assessment-history { padding:16px; } .dashboard-assessment-history-controls,.dashboard-assessment-history-date-form { align-items:stretch; flex-direction:column; } .dashboard-assessment-history-controls input,.dashboard-assessment-history-controls select,.dashboard-assessment-history-date-form button { width:100%; max-width:none; } }
    </style>

</head>

<body class="role-dashboard assessor-role">
<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="assessor_dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>Isabela permit operations</small></span></a>
        <div class="topbar-user"><span class="status-dot"></span><span><?= htmlspecialchars($_SESSION["full_name"]) ?></span><a class="button button-ghost" href="logout.php">Log out</a></div>
    </header>

    <main class="dashboard-main">
        <section class="hero-row role-hero">
            <div>
                <p class="eyebrow">ASSESSMENT REVIEW DESK</p>
                <h1>Your assessment desk</h1>
                <p class="lede">Welcome back, <?= htmlspecialchars($_SESSION["full_name"]) ?>. Review applications and prepare complete submissions for inspection.</p>
            </div>
            <span class="role-chip">ASSESSOR</span>
        </section>

        <section class="metric-grid role-metrics" aria-label="Assessment queue summary">
            <article class="metric-card accent"><span>Open applications</span><strong><?= (int) $queue_summary["total"] ?></strong><small>Ready for assessment review</small></article>
            <article class="metric-card"><span>New submissions</span><strong><?= (int) $queue_summary["submitted"] ?></strong><small>Submitted and not yet assessed</small></article>
            <article class="metric-card"><span>In assessment</span><strong><?= (int) $queue_summary["under_review"] + (int) $queue_summary["for_assessment"] ?></strong><small><?= (int) $queue_summary["under_review"] ?> under review · <?= (int) $queue_summary["for_assessment"] ?> for assessment</small></article>
        </section>

        <section class="panel role-action-panel">
            <div>
                <p class="eyebrow">NEXT STEP</p>
                <h2>Work through the assessment queue</h2>
                <p><?= (int) $queue_summary["total"] > 0 ? "Applications are ordered oldest first to help keep reviews moving." : "There are no applications waiting for assessment right now." ?></p>
            </div>
            <a class="role-queue-link" href="assessor_applications.php">Open assessment queue <span aria-hidden="true">→</span></a>
        </section>

        <section class="panel dashboard-assessment-history" aria-labelledby="dashboard-assessment-history-title">
            <h2 id="dashboard-assessment-history-title">Assessment Records</h2>
            <p class="dashboard-assessment-history-intro"><?= $valid_assessment_date ? "Saved assessments for " . htmlspecialchars(date("F j, Y", strtotime($assessment_date))) . ", with printable fee statements." : "Your latest 50 saved assessments, with printable fee statements. Choose a date to view older records." ?></p>
            <div class="dashboard-assessment-history-controls">
                <form class="dashboard-assessment-history-date-form" method="get" action="assessor_dashboard.php">
                    <input type="date" name="assessment_date" aria-label="Find assessments by date" value="<?= htmlspecialchars($assessment_date, ENT_QUOTES, "UTF-8") ?>">
                    <button type="submit">View date</button>
                    <?php if ($valid_assessment_date): ?>
                        <a class="button button-ghost" href="assessor_dashboard.php">Latest 50</a>
                    <?php endif; ?>
                </form>
                <input type="search" id="dashboard-assessment-search" placeholder="Search assessment records..." aria-label="Search assessment records">
                <select id="dashboard-assessment-status" aria-label="Filter assessment records by application status">
                    <option value="">All statuses</option>
                    <?php foreach ($assessment_status_options as $status_value => $status_label): ?>
                        <option value="<?= htmlspecialchars($status_value, ENT_QUOTES, "UTF-8") ?>"><?= htmlspecialchars($status_label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($assessment_date_error !== ""): ?>
                <p class="message" role="alert"><?= htmlspecialchars($assessment_date_error) ?></p>
            <?php endif; ?>
            <?php if ($assessment_records === []): ?>
                <p class="dashboard-assessment-history-empty"><?= $valid_assessment_date ? "No assessments were saved on this date." : "You have not completed any assessments yet." ?></p>
            <?php else: ?>
                <div class="dashboard-assessment-history-table-wrap" role="region" aria-label="Saved assessment records" tabindex="0">
                    <table class="dashboard-assessment-history-table">
                        <thead>
                            <tr>
                                <th scope="col">Application</th>
                                <th scope="col">Business</th>
                                <th scope="col">Owner</th>
                                <th scope="col">Assessed</th>
                                <th scope="col">Total assessed</th>
                                <th scope="col">Application status</th>
                                <th scope="col">Receipt</th>
                            </tr>
                        </thead>
                        <tbody id="dashboard-assessment-records">
                            <?php foreach ($assessment_records as $record): ?>
                                <tr data-status="<?= htmlspecialchars($record["application_status"], ENT_QUOTES, "UTF-8") ?>">
                                    <td class="history-application"><?= htmlspecialchars($record["application_number"]) ?></td>
                                    <td><?= htmlspecialchars($record["business_name"]) ?></td>
                                    <td><?= htmlspecialchars($record["owner_name"] ?: "Not provided") ?></td>
                                    <td><?= htmlspecialchars($record["created_at"]) ?></td>
                                    <td>PHP <?= number_format((float) $record["total_amount"], 2) ?></td>
                                    <td><span class="history-status"><?= htmlspecialchars(strtoupper(str_replace("_", " ", $record["application_status"]))) ?></span></td>
                                    <td><a class="history-receipt" href="print_assessment_receipt.php?id=<?= (int) $record["application_id"] ?>&amp;assessment_id=<?= (int) $record["assessment_id"] ?>">View / Print</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="dashboard-assessment-history-empty" id="dashboard-assessment-empty" hidden>No assessment records match your search and status filter.</p>
            <?php endif; ?>
        </section>
    </main>
</div>

<script>
const assessmentSearch = document.getElementById("dashboard-assessment-search");
const assessmentStatus = document.getElementById("dashboard-assessment-status");
const assessmentRows = Array.from(document.querySelectorAll("#dashboard-assessment-records tr"));
const assessmentEmpty = document.getElementById("dashboard-assessment-empty");

function filterAssessmentRecords() {
    const query = assessmentSearch.value.trim().toLowerCase();
    const status = assessmentStatus.value;
    let visibleCount = 0;
    assessmentRows.forEach((row) => {
        const matches = row.textContent.toLowerCase().includes(query)
            && (status === "" || row.dataset.status === status);
        row.hidden = !matches;
        if (matches) visibleCount++;
    });
    if (assessmentEmpty) assessmentEmpty.hidden = assessmentRows.length === 0 || visibleCount > 0;
}

assessmentSearch?.addEventListener("input", filterAssessmentRecords);
assessmentStatus?.addEventListener("change", filterAssessmentRecords);
</script>

</body>

</html>
