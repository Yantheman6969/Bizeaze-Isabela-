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

$success_message = "";
if (isset($_GET["success"]) && $_GET["success"] === "1") {
    $success_message = "Permit updated successfully.";
}

$stmt = $conn->prepare("

    SELECT

        business_permits.id,

        business_permits.permit_number,

        business_permits.issue_date,

        business_permits.expiry_date,

        business_permits.status,

        permit_applications.application_number,

        businesses.business_name,

        businesses.owner_name

    FROM business_permits

    INNER JOIN permit_applications

        ON business_permits.application_id
        = permit_applications.id

    INNER JOIN businesses

        ON permit_applications.business_id
        = businesses.id

    ORDER BY business_permits.id DESC

");

$stmt->execute();

$result = $stmt->get_result();

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Issued Permits - BIZEASE
    </title>

        <link rel="stylesheet"
            href="style.css?v=20260922">
    <style>
        .issued-permits-table-wrap { overflow-x:auto; border:1px solid #dce7d2; border-radius:12px; background:#fff; box-shadow:0 8px 22px rgba(49,70,33,.06); }
        .issued-permits-table { width:100%; min-width:820px; border-collapse:collapse; text-align:left; }
        .issued-permits-table th { padding:14px 16px; color:#435d2a; border-bottom:1px solid #dce7d2; background:#f0f7e9; font-size:11px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; white-space:nowrap; }
        .issued-permits-table td { padding:14px 16px; color:#43504a; border-bottom:1px solid #e8eee4; font-size:13px; vertical-align:middle; }
        .issued-permits-table tbody tr:last-child td { border-bottom:0; }
        .issued-permits-table tbody tr:hover { background:#fafcf8; }
        .issued-permits-table .permit-number { color:#263a28; font-weight:750; white-space:nowrap; }
        .issued-permits-table .permit-status { display:inline-flex; padding:6px 9px; border-radius:20px; color:#435d2a; background:#e6f2dd; font-size:10px; font-weight:800; white-space:nowrap; }
        .issued-permits-table .permit-print-link { display:inline-flex; justify-content:center; padding:8px 11px; border:1px solid #cbd9c0; border-radius:8px; color:#435d2a; background:#f0f7e9; font-size:12px; font-weight:700; text-decoration:none; white-space:nowrap; }
        .issued-permits-table .permit-print-link:hover { border-color:#435d2a; color:#fff; background:#526d31; }
        .issued-permits-searchbar { display:flex; align-items:center; justify-content:space-between; gap:14px; margin:0 0 14px; }
        .issued-permits-search { width:min(100%,420px); min-height:44px; padding:0 13px; border:1px solid #cbd9c0; border-radius:8px; color:#263a28; background:#fff; font:inherit; }
        .issued-permits-search:focus { border-color:#526d31; outline:3px solid rgba(82,109,49,.16); }
        .issued-permits-result-count { margin:0; color:#607168; font-size:12px; }
        .issued-permits-no-match { display:none; margin:14px 0; color:#607168; font-size:13px; }
        .issued-permits-no-match.is-visible { display:block; }
        @media(max-width:600px) { .issued-permits-searchbar { align-items:stretch; flex-direction:column; } .issued-permits-search { width:100%; } }
        @media(max-width:760px) { .issued-permits-table-wrap { margin-inline:-4px; } }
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

    <h1>BIZEASE_Isabela</h1>

    <h2>Issued Business Permits</h2>

    <?php if ($success_message !== ""): ?>
        <p class="message"><?= htmlspecialchars($success_message) ?></p>
    <?php endif; ?>

    <hr>


    <?php if ($result->num_rows === 0): ?>

        <p>
            No business permits have been issued yet.
        </p>

    <?php else: ?>

        <div class="issued-permits-searchbar">
            <input class="issued-permits-search" id="issued-permits-search" type="search" placeholder="Search permit, business, owner, or application..." aria-label="Search issued permits">
            <p class="issued-permits-result-count" id="issued-permits-result-count" aria-live="polite"></p>
        </div>

        <div class="issued-permits-table-wrap">
            <table class="issued-permits-table">
                <thead>
                    <tr>
                        <th scope="col">Permit number</th>
                        <th scope="col">Business</th>
                        <th scope="col">Owner</th>
                        <th scope="col">Application</th>
                        <th scope="col">Issue date</th>
                        <th scope="col">Expiry date</th>
                        <th scope="col">Status</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($permit = $result->fetch_assoc()): ?>
                        <tr class="issued-permit-row">
                            <td class="permit-number"><?= htmlspecialchars($permit["permit_number"]) ?></td>
                            <td><?= htmlspecialchars($permit["business_name"]) ?></td>
                            <td><?= htmlspecialchars($permit["owner_name"] ?: "Not provided") ?></td>
                            <td><?= htmlspecialchars($permit["application_number"]) ?></td>
                            <td><?= htmlspecialchars($permit["issue_date"]) ?></td>
                            <td><?= htmlspecialchars($permit["expiry_date"]) ?></td>
                            <td><span class="permit-status"><?= htmlspecialchars(strtoupper(str_replace("_", " ", $permit["status"]))) ?></span></td>
                            <td>
                                <div style="display:flex; flex-wrap:wrap; gap:8px;">
                                    <a class="permit-print-link" href="print_permit.php?id=<?= (int) $permit["id"] ?>" target="_blank" rel="noopener">Print Permit</a>
                                    <a class="permit-print-link" href="admin_permit_edit.php?id=<?= (int) $permit["id"] ?>">Edit Permit</a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <p class="issued-permits-no-match" id="issued-permits-no-match" aria-live="polite">No permits match your search.</p>


    <?php endif; ?>


</div>

    </main>
</div>

<script>
const permitSearch = document.getElementById("issued-permits-search");
const permitRows = Array.from(document.querySelectorAll(".issued-permit-row"));
const permitResultCount = document.getElementById("issued-permits-result-count");
const permitNoMatch = document.getElementById("issued-permits-no-match");

function filterIssuedPermits() {
    const query = (permitSearch?.value ?? "").trim().toLowerCase();
    let visibleCount = 0;

    permitRows.forEach((row) => {
        const matches = row.textContent.toLowerCase().includes(query);
        row.hidden = !matches;
        if (matches) visibleCount += 1;
    });

    if (permitResultCount) permitResultCount.textContent = `${visibleCount} of ${permitRows.length} permits`;
    permitNoMatch?.classList.toggle("is-visible", query !== "" && visibleCount === 0);
}

permitSearch?.addEventListener("input", filterIssuedPermits);
filterIssuedPermits();
</script>

</body>

</html>

<?php

$stmt->close();

?>