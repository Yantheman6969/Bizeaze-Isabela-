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

$assessor_id = (int) $_SESSION["user_id"];
$assessment_success_message = (string) ($_SESSION["assessment_success_message"] ?? "");
unset($_SESSION["assessment_success_message"]);


/*
|--------------------------------------------------------------------------
| Get submitted applications
|--------------------------------------------------------------------------
*/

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

        ON permit_applications.business_id
        = businesses.id

    WHERE permit_applications.status
        IN ('submitted', 'under_review', 'for_assessment')

    ORDER BY permit_applications.application_date DESC, permit_applications.id DESC

");


$stmt->execute();

$result = $stmt->get_result();

$application_status_options = [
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
        Applications - BIZEASE
    </title>

        <link rel="stylesheet"
            href="style.css?v=20260926">
    <style>
        .assessor-queue-table-wrap { max-height:min(42vh,360px); overflow:auto; border:1px solid #dce7d2; border-radius:12px; background:#fff; box-shadow:0 8px 22px rgba(49,70,33,.06); overscroll-behavior:contain; }
        .assessor-queue-table { width:100%; table-layout:fixed; border-collapse:separate; border-spacing:0; text-align:left; }
        .assessor-queue-table thead th { position:sticky; top:0; z-index:2; padding:11px 12px; color:#435d2a; border-right:1px solid #dce7d2; border-bottom:1px solid #dce7d2; background:#f0f7e9; box-shadow:0 1px 0 #dce7d2; font-size:11px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; white-space:normal; }
        .assessor-queue-table td { padding:11px 12px; color:#43504a; border-right:1px solid #e0e9da; border-bottom:1px solid #e8eee4; font-size:13px; vertical-align:middle; overflow-wrap:anywhere; }
        .assessor-queue-table th:last-child, .assessor-queue-table td:last-child { border-right:0; }
        .assessor-queue-table tbody tr:last-child td { border-bottom:0; }
        .assessor-queue-table tbody tr:hover { background:#fafcf8; }
        .assessor-queue-table .application-number { color:#263a28; font-weight:750; white-space:normal; overflow-wrap:anywhere; }
        .assessor-queue-table .application-status { display:inline-flex; padding:6px 9px; border-radius:20px; color:#66500c; background:#fff4c9; font-size:10px; font-weight:800; white-space:nowrap; }
        .assessor-queue-table .application-action { display:inline-flex; justify-content:center; padding:8px 10px; border:1px solid #cbd9c0; border-radius:8px; color:#435d2a; background:#f0f7e9; font-size:12px; font-weight:700; text-decoration:none; white-space:nowrap; }
        .assessor-queue-table .application-action:hover { border-color:#435d2a; color:#fff; background:#526d31; }
        .assessor-applications-page .topbar-user .button.button-ghost { border-color:#cbd9c0; color:#435d2a; background:#f0f7e9; }
        .assessor-applications-page .topbar-user .button.button-ghost:hover { border-color:#435d2a; color:#fff; background:#526d31; }
        .assessor-applications-page .assessor-queue-table .application-action { color:#fff; background:#526d31; }
        .assessor-applications-page .assessor-queue-table .application-action:hover { color:#fff; background:#435d2a; }
        .assessor-table-controls { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:16px; }
        .assessor-queue-search, .assessor-status-filter { width:auto; min-height:44px; margin:0; padding:0 14px; border:1px solid #cbd9c0; border-radius:8px; color:#263a28; background:#fff; font:inherit; }
        .assessor-queue-search { flex:1 1 320px; min-width:220px; }
        .assessor-status-filter { flex:0 1 230px; cursor:pointer; }
        .assessor-queue-search:focus, .assessor-status-filter:focus { border-color:#526d31; outline:3px solid rgba(82,109,49,.16); }
        .assessor-search-empty { display:none; margin:14px 0; color:#607168; font-size:13px; }
        .assessor-search-empty.is-visible { display:block; }
        @media (max-width:760px) { .assessor-table-controls { flex-direction:column; } .assessor-queue-search, .assessor-status-filter { width:100%; min-width:0; flex-basis:auto; } }
        @media (max-width:760px) { .assessor-queue-table-wrap { margin-inline:-4px; } .assessor-queue-table thead th { padding:9px 6px; font-size:9px; letter-spacing:0; white-space:normal; } .assessor-queue-table td { padding:9px 6px; font-size:11px; } .assessor-queue-table .application-status { padding:5px; font-size:9px; white-space:normal; } .assessor-queue-table .application-action { padding:6px; font-size:10px; white-space:normal; } }
    </style>

</head>

<body class="admin-list-page assessor-applications-page">
<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>Isabela permit operations</small></span></a>
        <div class="topbar-user"><span class="status-dot"></span><?= htmlspecialchars($_SESSION["full_name"]) ?><a class="button button-ghost" href="assessor_dashboard.php">Back to Dashboard</a><a class="button button-ghost" href="logout.php">Log out</a></div>
    </header>
    <main class="dashboard-main legacy-main">
<div class="container">

    <section class="list-hero"><div><p class="eyebrow">ASSESSMENT WORK QUEUE</p><h1>Applications for assessment</h1><p>Review submitted businesses, calculate fees, and send complete files to inspection.</p></div><div class="queue-total"><strong><?= (int) $result->num_rows ?></strong><span>waiting for assessment</span></div></section>

    <?php if ($assessment_success_message !== ""): ?>
        <p class="message" role="status"><?= htmlspecialchars($assessment_success_message) ?></p>
    <?php endif; ?>

    <?php if ($result->num_rows === 0): ?>

        <p>
            There are currently no applications
            waiting for assessment.
        </p>


    <?php else: ?>

        <div class="assessor-table-controls">
            <input class="assessor-queue-search" id="assessor-queue-search" type="search" placeholder="Search application, business, owner, or address..." aria-label="Search applications for assessment">
            <select class="assessor-status-filter" id="assessor-queue-status" aria-label="Filter applications by status">
                <option value="">All statuses</option>
                <?php foreach ($application_status_options as $status_value => $status_label): ?>
                    <option value="<?= htmlspecialchars($status_value) ?>"><?= htmlspecialchars($status_label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="assessor-queue-table-wrap" role="region" aria-label="Applications waiting for assessment" tabindex="0">
            <table class="assessor-queue-table" data-assessor-queue>
                <thead>
                    <tr>
                        <th scope="col">Application</th>
                        <th scope="col">Business</th>
                        <th scope="col">Owner</th>
                        <th scope="col">Business type</th>
                        <th scope="col">Address</th>
                        <th scope="col">Application type</th>
                        <th scope="col">Status</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($application = $result->fetch_assoc()): ?>
                        <tr data-status="<?= htmlspecialchars($application["status"]) ?>">
                            <td class="application-number"><?= htmlspecialchars($application["application_number"]) ?></td>
                            <td><?= htmlspecialchars($application["business_name"]) ?></td>
                            <td><?= htmlspecialchars($application["owner_name"] ?: "Not provided") ?></td>
                            <td><?= htmlspecialchars($application["business_type"]) ?></td>
                            <td><?= htmlspecialchars($application["business_address"]) ?></td>
                            <td><?= htmlspecialchars(ucfirst($application["application_type"])) ?></td>
                            <td><span class="application-status"><?= htmlspecialchars(strtoupper(str_replace("_", " ", $application["status"]))) ?></span></td>
                            <td><a class="application-action" href="assess_application.php?id=<?= (int) $application["id"] ?>">Review / Assess</a></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <p class="assessor-search-empty" id="assessor-search-empty" aria-live="polite">No applications match your search and status filter.</p>


    <?php endif; ?>

</div>
    </main>
</div>

<script>
function setupAssessorTableFilters(tableSelector, searchId, statusId, emptyId) {
    const table = document.querySelector(tableSelector);
    const search = document.getElementById(searchId);
    const statusFilter = document.getElementById(statusId);
    const emptyMessage = document.getElementById(emptyId);
    const rows = Array.from(table?.querySelectorAll('tbody tr') ?? []);

    const applyFilters = () => {
        const query = search.value.trim().toLowerCase();
        const selectedStatus = statusFilter.value;
        let visibleRows = 0;

        rows.forEach((row) => {
            const matches = row.textContent.toLowerCase().includes(query)
                && (selectedStatus === '' || row.dataset.status === selectedStatus);
            row.hidden = !matches;
            if (matches) visibleRows += 1;
        });

        emptyMessage?.classList.toggle('is-visible', rows.length > 0 && visibleRows === 0);
    };

    search?.addEventListener('input', applyFilters);
    statusFilter?.addEventListener('change', applyFilters);
}

setupAssessorTableFilters('[data-assessor-queue]', 'assessor-queue-search', 'assessor-queue-status', 'assessor-search-empty');
</script>

</body>

</html>

<?php

$stmt->close();

?>
