<?php

session_start();

require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if ($_SESSION["role"] !== "admin") {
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

    ORDER BY permit_applications.application_date DESC

");

$stmt->execute();

$result = $stmt->get_result();
$applications = $result->fetch_all(MYSQLI_ASSOC);
$approved_applications = array_values(array_filter(
    $applications,
    static fn($application) => strtolower((string) $application["status"]) === "approved"
));
$not_approved_applications = array_values(array_filter(
    $applications,
    static fn($application) => strtolower((string) $application["status"]) !== "approved"
));
$total_applications = count($applications);

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Permit Applications - BIZEASE
    </title>

        <link rel="stylesheet"
            href="style.css?v=20260923">
        <style>
            .admin-applications-table-wrap { max-height:min(55vh,420px); overflow-y:auto; overflow-x:auto; border:1px solid #dce7d2; border-radius:12px; background:#fff; box-shadow:0 8px 22px rgba(49,70,33,.06); overscroll-behavior:contain; scroll-behavior:smooth; }
            .admin-applications-table { width:100%; min-width:980px; border-collapse:separate; border-spacing:0; text-align:left; }
            .admin-applications-table th { position:sticky; top:0; z-index:2; padding:14px 16px; color:#435d2a; border-right:1px solid #dce7d2; border-bottom:1px solid #cbd9c0; background:#f0f7e9; box-shadow:0 2px 0 rgba(67,93,42,.08); font-size:11px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; white-space:nowrap; }
            .admin-applications-table td { padding:14px 16px; color:#43504a; border-right:1px solid #e0e9da; border-bottom:1px solid #e8eee4; font-size:13px; vertical-align:middle; }
            .admin-applications-table th:last-child, .admin-applications-table td:last-child { border-right:0; }
            .admin-applications-table tbody tr:last-child td { border-bottom:0; }
            .admin-applications-table tbody tr:hover { background:#fafcf8; }
            .admin-applications-table .application-number { color:#263a28; font-weight:750; white-space:nowrap; }
            .admin-applications-table .application-status { display:inline-flex; padding:6px 9px; border-radius:20px; color:#66500c; background:#fff4c9; font-size:10px; font-weight:800; white-space:nowrap; }
            .admin-applications-table .application-actions { display:flex; flex-wrap:wrap; gap:7px; }
            .admin-applications-table .application-action { display:inline-flex; justify-content:center; padding:8px 10px; border:1px solid #cbd9c0; border-radius:8px; color:#435d2a; background:#f0f7e9; font-size:12px; font-weight:700; text-decoration:none; white-space:nowrap; }
            .admin-applications-table .application-action:hover { border-color:#435d2a; color:#fff; background:#526d31; }
            .application-tools { display:flex; align-items:center; justify-content:space-between; gap:16px; margin:20px 0 14px; }
            .application-search { width:min(100%,420px); min-height:44px; padding:0 14px; border:1px solid #cbd9c0; border-radius:8px; color:#263a28; background:#fff; font:inherit; }
            .application-search:focus { border-color:#526d31; outline:3px solid rgba(82,109,49,.16); }
            .application-tabs { display:flex; gap:6px; padding:4px; border:1px solid #dce7d2; border-radius:9px; background:#f0f7e9; }
            .application-tab { min-height:36px; padding:0 12px; border:0; border-radius:6px; color:#52645b; background:transparent; cursor:pointer; font:700 12px Arial, sans-serif; white-space:nowrap; }
            .application-tab[aria-selected="true"] { color:#fff; background:#526d31; }
            .application-group[hidden], .application-row[hidden] { display:none; }
            .application-group-heading { margin:22px 0 10px; color:#435d2a; font-size:17px; }
            .application-empty-filter { display:none; margin:14px 0; color:#607168; font-size:13px; }
            .application-empty-filter.is-visible { display:block; }
            @media (max-width:760px) { .application-tools { align-items:stretch; flex-direction:column; } .application-search { width:100%; } .application-tabs { align-self:flex-start; max-width:100%; overflow-x:auto; } }
            @media (max-width:760px) { .admin-applications-table-wrap { margin-inline:-4px; } }
        </style>

</head>

<body class="admin-list-page">

<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>Isabela permit operations</small></span></a>
        <div class="topbar-user"><span class="status-dot"></span><?= htmlspecialchars($_SESSION["full_name"]) ?><a class="button button-ghost" href="dashboard.php">Back to Dashboard</a><a class="button button-ghost" href="logout.php">Log out</a></div>
    </header>
    <main class="dashboard-main legacy-main">
<div class="container">

    <section class="list-hero">
        <div>
            <p class="eyebrow">PERMIT COMMAND CENTER</p>
            <h1>Permit applications</h1>

            <p>Review every business submission and move it through the approval process.</p>
        </div>
        <div class="queue-total"><strong><?= $total_applications ?></strong><span>applications in queue</span></div>
    </section>


    <?php if ($total_applications === 0): ?>

        <p>
            No permit applications found.
        </p>

    <?php else: ?>
        <div class="application-tools">
            <input class="application-search" id="application-search" type="search" placeholder="Search number, business, owner, address..." aria-label="Search permit applications">
            <div class="application-tabs" role="tablist" aria-label="Filter applications by approval status">
                <button class="application-tab" type="button" role="tab" aria-selected="true" data-application-filter="not-approved">Not approved (<?= count($not_approved_applications) ?>)</button>
                <button class="application-tab" type="button" role="tab" aria-selected="false" data-application-filter="approved">Approved (<?= count($approved_applications) ?>)</button>
                <button class="application-tab" type="button" role="tab" aria-selected="false" data-application-filter="all">All (<?= $total_applications ?>)</button>
            </div>
        </div>

        <?php foreach (["not-approved" => $not_approved_applications, "approved" => $approved_applications] as $group_name => $group_applications): ?>
            <section class="application-group" data-application-group="<?= $group_name ?>" <?= $group_name === "approved" ? "hidden" : "" ?>>
                <h2 class="application-group-heading"><?= $group_name === "approved" ? "Approved Applications" : "Applications Awaiting Approval" ?></h2>
                <?php if ($group_applications === []): ?>
                    <p>No <?= $group_name === "approved" ? "approved" : "pending" ?> applications.</p>
                <?php else: ?>
                    <div class="admin-applications-table-wrap">
                        <table class="admin-applications-table">
                            <thead>
                                <tr>
                                    <th scope="col">Application</th>
                                    <th scope="col">Business</th>
                                    <th scope="col">Owner</th>
                                    <th scope="col">Business type</th>
                                    <th scope="col">Address</th>
                                    <th scope="col">Application type</th>
                                    <th scope="col">Submitted</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($group_applications as $application): ?>
                                    <tr class="application-row">
                                        <td class="application-number"><?= htmlspecialchars($application["application_number"]) ?></td>
                                        <td><?= htmlspecialchars($application["business_name"]) ?></td>
                                        <td><?= htmlspecialchars($application["owner_name"] ?: "Not provided") ?></td>
                                        <td><?= htmlspecialchars($application["business_type"]) ?></td>
                                        <td><?= htmlspecialchars($application["business_address"]) ?></td>
                                        <td><?= htmlspecialchars(ucfirst($application["application_type"])) ?></td>
                                        <td><?= htmlspecialchars($application["application_date"]) ?></td>
                                        <td><span class="application-status"><?= htmlspecialchars(strtoupper(str_replace("_", " ", $application["status"]))) ?></span></td>
                                        <td>
                                            <div class="application-actions">
                                                <?php if ($application["status"] === "under_review"): ?>
                                                    <a class="application-action" href="approve_application.php?id=<?= (int) $application["id"] ?>">Review / Decide</a>
                                                <?php endif; ?>
                                                <a class="application-action" href="application_view.php?id=<?= (int) $application["id"] ?>">View documents / checklists</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <p class="application-empty-filter" aria-live="polite">No applications match your search.</p>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>


</div>

    </main>
</div>

<script>
const applicationSearch = document.getElementById("application-search");
const applicationTabs = document.querySelectorAll(".application-tab");
const applicationGroups = document.querySelectorAll(".application-group");
let activeApplicationFilter = "not-approved";

function filterApplications() {
    const query = (applicationSearch?.value ?? "").trim().toLowerCase();

    applicationGroups.forEach((group) => {
        const isActiveGroup = activeApplicationFilter === "all"
            || group.dataset.applicationGroup === activeApplicationFilter;
        group.hidden = !isActiveGroup;

        let matchingRows = 0;
        group.querySelectorAll(".application-row").forEach((row) => {
            const matches = row.textContent.toLowerCase().includes(query);
            row.hidden = !matches;
            if (matches) matchingRows += 1;
        });

        const emptyMessage = group.querySelector(".application-empty-filter");
        emptyMessage?.classList.toggle("is-visible", isActiveGroup && query !== "" && matchingRows === 0);
    });
}

applicationTabs.forEach((tab) => {
    tab.addEventListener("click", () => {
        activeApplicationFilter = tab.dataset.applicationFilter;
        applicationTabs.forEach((item) => {
            item.setAttribute("aria-selected", String(item === tab));
        });
        filterApplications();
    });
});

applicationSearch?.addEventListener("input", filterApplications);
filterApplications();
</script>

</body>

</html>

<?php

$stmt->close();

?>
