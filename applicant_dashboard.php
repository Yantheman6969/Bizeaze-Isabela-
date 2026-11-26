<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];
$document_requirements = require __DIR__ . "/permit_requirements.php";
$stats = ["businesses" => 0, "applications" => 0, "approved" => 0];
$statement = $conn->prepare("SELECT COUNT(DISTINCT b.id) AS businesses, COUNT(pa.id) AS applications, COALESCE(SUM(pa.status IN ('approved', 'ready_for_pickup')), 0) AS approved FROM businesses b LEFT JOIN permit_applications pa ON pa.business_id = b.id WHERE b.user_id = ?");
if ($statement) {
    $statement->bind_param("i", $user_id);
    $statement->execute();
    $stats = $statement->get_result()->fetch_assoc() ?: $stats;
    $statement->close();
}
$notifications = [];
$notifications_statement = $conn->prepare("SELECT id, title, message, type, created_at FROM user_notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 5");
if ($notifications_statement) {
    $notifications_statement->bind_param("i", $user_id);
    $notifications_statement->execute();
    $notifications = $notifications_statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $notifications_statement->close();
}
$has_started = (int) $stats["businesses"] > 0 || (int) $stats["applications"] > 0;
$needs_correction_applications = 0;
$correction_statement = $conn->prepare("
        SELECT COUNT(DISTINCT pa.id) AS total
        FROM businesses b
        INNER JOIN permit_applications pa ON pa.business_id = b.id
        WHERE b.user_id = ?
            AND (
                pa.status = 'needs_correction'
                OR (
                    pa.status = 'for_reinspection'
                    AND EXISTS (
                        SELECT 1
                        FROM application_checklist_items aci
                        WHERE aci.application_id = pa.id
                            AND aci.reviewer_role = 'inspector'
                            AND aci.result = 'needs_correction'
                    )
                )
            )
");
if ($correction_statement) {
        $correction_statement->bind_param("i", $user_id);
        $correction_statement->execute();
        $needs_correction_applications = (int) ($correction_statement->get_result()->fetch_assoc()["total"] ?? 0);
        $correction_statement->close();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My BIZEASE Portal</title>
    <link rel="stylesheet" href="style.css?v=20260928">
    <style>
        .applicant-process { margin:30px 0 0; padding:26px 0 4px; border-top:1px solid #d9e7cf; }
        .applicant-process h2 { margin:0; color:#20372d; font:700 27px 'Space Grotesk',sans-serif; }
        .applicant-process-intro { margin:8px 0 28px; color:#607168; }
        .applicant-process-steps { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:24px 28px; }
        .applicant-process-step { position:relative; padding:20px 8px 4px 0; border-top:2px solid #cadabd; }
        .applicant-process-step::before { position:absolute; top:-9px; left:0; width:14px; height:14px; border:2px solid #f2f8ee; border-radius:50%; background:#526d31; content:""; }
        .applicant-process-number { display:block; margin-bottom:10px; color:#8b6720; font-size:11px; font-weight:800; letter-spacing:.08em; }
        .applicant-process-step h3 { margin:0 0 8px; color:#35452c; font-size:16px; }
        .applicant-process-step p { margin:0; color:#607168; font-size:13px; line-height:1.65; }
        .applicant-process-step a { display:inline-block; margin-top:12px; color:#435d2a; font-size:13px; font-weight:700; text-decoration:none; }
        .applicant-process-step a:hover { text-decoration:underline; }
        .applicant-requirements { margin:20px 0 30px; padding:24px 0; border-top:1px solid #d9e7cf; border-bottom:1px solid #d9e7cf; }
        .applicant-requirements h2 { margin:0; color:#20372d; font:700 25px 'Space Grotesk',sans-serif; }
        .applicant-requirements-intro { max-width:740px; margin:9px 0 20px; color:#607168; line-height:1.6; }
        .applicant-requirement-groups { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:28px; }
        .applicant-requirement-groups h3 { margin:0 0 10px; color:#435d2a; font-size:15px; }
        .applicant-requirement-groups ul { margin:0; padding-left:20px; color:#52645b; line-height:1.8; }
        .applicant-requirements-note { margin:18px 0 0; color:#607168; font-size:12px; }
        .applicant-correction-notice { display:flex; align-items:center; justify-content:space-between; gap:14px; margin:20px 0 0; padding:15px 18px; border:1px solid #edc780; border-left:4px solid #ba7118; color:#604312; background:#fff7e7; font-size:13px; line-height:1.5; }
        .applicant-correction-notice a { flex:0 0 auto; color:#74480c; font-weight:800; }
        .applicant-portal--started { display:flex; flex-direction:column; }
        .applicant-portal--started .applicant-topbar { order:0; }
        .applicant-portal--started .applicant-hero { order:1; }
        .applicant-portal--started .applicant-stat-grid { order:2; }
        .applicant-portal--started .applicant-service-grid { order:3; }
        .applicant-portal--started .applicant-process { order:4; }
        .applicant-portal--started .applicant-requirements { order:5; }
        @media (max-width:600px) { .applicant-requirement-groups { grid-template-columns:1fr; gap:18px; } }
        @media (max-width:760px) { .applicant-process-steps { grid-template-columns:1fr; gap:18px; border-left:2px solid #cadabd; margin-left:7px; } .applicant-process-step { padding:0 0 4px 22px; border-top:0; } .applicant-process-step::before { top:1px; left:-9px; } }
    </style>
</head>
<body class="applicant-portal-page">
<main class="applicant-portal<?= $has_started ? " applicant-portal--started" : "" ?>">
    <header class="applicant-topbar">
        <a class="brand" href="applicant_dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>My business portal</small></span></a>
        <a class="button button-ghost" href="logout.php">Log out</a>
    </header>
    <section class="applicant-hero">
        <p class="eyebrow">YOUR BUSINESS PORTAL</p>
        <h1>Hello, <?= htmlspecialchars($_SESSION["full_name"]) ?>.</h1>
        <p>Everything you need to register your business, submit permits, and follow each update in one place.</p>
    </section>
    <?php if (!empty($notifications)): ?>
        <aside class="applicant-correction-notice" role="status" style="border-color:#1f7a4f; border-left-color:#1f7a4f; background:#edfdf6; color:#14432d;">
            <div>
                <strong>Notifications</strong>
                <?php foreach ($notifications as $notification): ?>
                    <div style="margin-top:8px; display:block;">
                        <strong><?= htmlspecialchars($notification["title"]) ?>:</strong>
                        <?= htmlspecialchars($notification["message"]) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </aside>
    <?php endif; ?>
    <?php if ($needs_correction_applications > 0): ?>
        <aside class="applicant-correction-notice" role="alert">
            <span><strong>Action needed:</strong> <?= $needs_correction_applications ?> application<?= $needs_correction_applications === 1 ? " needs" : "s need" ?> correction. Review the feedback in My Applications.</span>
            <a href="my_applications.php">Review feedback</a>
        </aside>
    <?php endif; ?>
    <section class="applicant-stat-grid">
        <div><span>My businesses</span><strong><?= (int) $stats["businesses"] ?></strong><small>Saved business profiles</small></div>
        <div><span>My applications</span><strong><?= (int) $stats["applications"] ?></strong><small>Permit submissions</small></div>
        <div><span>Approved permits</span><strong><?= (int) $stats["approved"] ?></strong><small>Ready or completed</small></div>
    </section>
    <section class="applicant-process" aria-labelledby="applicant-process-title">
        <p class="eyebrow">YOUR PERMIT JOURNEY</p>
        <h2 id="applicant-process-title">Get your permit or clearance</h2>
        <p class="applicant-process-intro">Follow these steps for a new permit or renewal. Required supporting clearances are listed in the document checklist below.</p>
        <div class="applicant-process-steps">
            <article class="applicant-process-step">
                <span class="applicant-process-number">STEP 01</span>
                <?php if ($has_started): ?>
                    <h3>Check your business profile</h3>
                    <p>Confirm the owner, address, barangay, and saved location are current before starting or renewing an application.</p>
                    <a href="my_businesses.php">View my businesses</a>
                <?php else: ?>
                    <h3>Register your business</h3>
                    <p>Create a business profile with the correct owner, address, barangay, and location before applying.</p>
                    <a href="business_register.php">Register a business</a>
                <?php endif; ?>
            </article>
            <article class="applicant-process-step">
                <span class="applicant-process-number">STEP 02</span>
                <h3>Prepare your documents</h3>
                <p>Check the requirements for a new permit or renewal. Get clearances from their issuing offices and prepare readable scans or photos.</p>
                <a href="#applicant-document-checklist">See document checklist</a>
            </article>
            <article class="applicant-process-step">
                <span class="applicant-process-number">STEP 03</span>
                <h3>Submit your application</h3>
                <p>Choose your registered business, select new permit or renewal, and upload every required document.</p>
                <a href="my_businesses.php">Choose a business</a>
            </article>
            <article class="applicant-process-step">
                <span class="applicant-process-number">STEP 04</span>
                <h3>Complete assessment and fees</h3>
                <p>The assessor checks your documents and calculates fees. Follow BPLO payment instructions; the assessment statement is not proof of payment and this portal does not record payments.</p>
                <a href="my_applications.php">Track status and feedback</a>
            </article>
            <article class="applicant-process-step">
                <span class="applicant-process-number">STEP 05</span>
                <h3>Attend the site inspection</h3>
                <p>After assessment, an inspector checks the registered premises. If corrections or a reinspection are requested, review the feedback and follow the instructions shown with your application.</p>
                <a href="my_applications.php">Review application updates</a>
            </article>
            <article class="applicant-process-step">
                <span class="applicant-process-number">STEP 06</span>
                <h3>Wait for final review and release</h3>
                <p>The office completes its final review. Once approved, open your application to view or print the issued business permit when available, or follow the office’s collection instructions.</p>
                <a href="my_applications.php">View applications</a>
            </article>
        </div>
    </section>
    <section class="applicant-requirements" id="applicant-document-checklist" aria-labelledby="applicant-document-checklist-title">
        <p class="eyebrow">DOCUMENT CHECKLIST</p>
        <h2 id="applicant-document-checklist-title">Documents for your permit application</h2>
        <p class="applicant-requirements-intro">Collect the documents for your application type from the relevant offices, then upload them under <strong>My Businesses → Apply for Permit</strong>. Some may require an in-person visit.</p>
        <div class="applicant-requirement-groups">
            <?php foreach ($document_requirements as $type => $requirements): ?>
                <div>
                    <h3><?= $type === "new" ? "New business permit" : "Permit renewal" ?></h3>
                    <ul>
                        <?php foreach ($requirements as $requirement): ?>
                            <li><?= htmlspecialchars($requirement) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="applicant-requirements-note">This is a standard starting checklist. Isabela BPLO may request additional or different documents based on your business type.</p>
    </section>
    <section class="applicant-service-grid">
        <a class="applicant-service start" href="business_register.php"><span>+</span><h2>Register a business</h2><p>Set up a new business profile and save its location.</p><b>Start registration →</b></a>
        <a class="applicant-service progress" href="my_applications.php"><span>✓</span><h2>Track applications</h2><p>See current permit status, notices, and next steps.</p><b>View applications →</b></a>
        <a class="applicant-service places" href="my_businesses.php"><span>⌂</span><h2>My businesses</h2><p>Review your business details and apply for a permit.</p><b>View businesses →</b></a>
    </section>
</main>
</body>
</html>
