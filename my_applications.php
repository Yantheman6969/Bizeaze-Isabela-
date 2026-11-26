<?php
session_start();
require_once "db.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.php"); exit; }
$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
if (!in_array($role, ["applicant", "user"], true)) { die("Access denied."); }
$application_success_message = (string) ($_SESSION["application_success_message"] ?? "");
unset($_SESSION["application_success_message"]);
$user_id = (int) $_SESSION["user_id"];
$stmt = $conn->prepare("SELECT pa.id, pa.application_number, pa.application_type, pa.application_date, pa.status, pa.remarks, b.business_name, b.business_type, EXISTS (SELECT 1 FROM assessments a WHERE a.application_id = pa.id) AS has_assessment, (pa.status = 'needs_correction' OR (pa.status = 'for_reinspection' AND EXISTS (SELECT 1 FROM application_checklist_items aci WHERE aci.application_id = pa.id AND aci.reviewer_role = 'inspector' AND aci.result = 'needs_correction'))) AS needs_correction, (SELECT bp.id FROM business_permits bp WHERE bp.application_id = pa.id ORDER BY bp.id DESC LIMIT 1) AS business_permit_id, (SELECT bp.permit_number FROM business_permits bp WHERE bp.application_id = pa.id ORDER BY bp.id DESC LIMIT 1) AS business_permit_number, (SELECT bp.status FROM business_permits bp WHERE bp.application_id = pa.id ORDER BY bp.id DESC LIMIT 1) AS business_permit_status FROM permit_applications pa INNER JOIN businesses b ON pa.business_id = b.id WHERE b.user_id = ? ORDER BY pa.id DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$total = count($applications);
$notifications = [];
$notifications_stmt = $conn->prepare("SELECT id, title, message, created_at FROM user_notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 5");
if ($notifications_stmt) {
  $notifications_stmt->bind_param("i", $user_id);
  $notifications_stmt->execute();
  $notifications = $notifications_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $notifications_stmt->close();
}
$active = count(array_filter($applications, static fn($application) => !in_array(strtolower((string) $application["status"]), ["approved", "ready_for_pickup", "rejected"], true)));
$approved = count(array_filter($applications, static fn($application) => in_array(strtolower((string) $application["status"]), ["approved", "ready_for_pickup"], true)));
$documents_to_correct = count(array_filter($applications, static fn($application) => strtolower((string) $application["status"]) === "needs_correction"));
$first_correction_application_id = 0;
foreach ($applications as $application) {
    if (strtolower((string) $application["status"]) === "needs_correction") {
        $first_correction_application_id = (int) $application["id"];
        break;
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Track Applications | BIZEASE</title><link rel="stylesheet" href="style.css?v=20260922"><style>
  .applicant-applications-table-wrap { max-height:min(55vh,420px); overflow:auto; border:1px solid #dce7d2; border-radius:12px; background:#fff; box-shadow:0 8px 22px rgba(49,70,33,.06); overscroll-behavior:contain; scroll-behavior:smooth; }
  .applicant-applications-table { width:100%; min-width:980px; border-collapse:separate; border-spacing:0; text-align:left; }
  .applicant-applications-table thead th { position:sticky; top:0; z-index:2; padding:14px 16px; color:#435d2a; border-right:1px solid #dce7d2; border-bottom:1px solid #cbd9c0; background:#f0f7e9; box-shadow:0 2px 0 rgba(67,93,42,.08); font-size:11px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; white-space:nowrap; }
  .applicant-applications-table td { padding:14px 16px; color:#43504a; border-right:1px solid #e0e9da; border-bottom:1px solid #e8eee4; font-size:13px; vertical-align:middle; }
  .applicant-applications-table th:last-child, .applicant-applications-table td:last-child { border-right:0; }
  .applicant-applications-table tbody tr:last-child td { border-bottom:0; }
  .applicant-applications-table tbody tr:hover { background:#fafcf8; }
  .applicant-applications-table .application-number { color:#263a28; font-weight:750; white-space:nowrap; }
  .applicant-applications-table .application-status { display:inline-flex; padding:6px 9px; border-radius:20px; color:#66500c; background:#fff4c9; font-size:10px; font-weight:800; white-space:nowrap; }
  .applicant-applications-table .application-status.needs-correction { color:#74480c; background:#ffedc7; }
  .applicant-applications-table .application-status.for-reinspection { color:#07564f; background:#e3f2ed; }
  .applicant-applications-table .application-status.ready-for-pickup { color:#14432d; background:#dff7ea; }
  .applicant-applications-table .application-status-list { display:flex; flex-wrap:wrap; gap:6px; }
  .applicant-applications-table th:last-child { width:250px; }
  .applicant-applications-table .application-actions { display:flex; flex-direction:column; align-items:stretch; gap:7px; width:min(100%,220px); }
  .applicant-applications-table tr.needs-correction-row { background:#fff8e8; }
  .applicant-applications-table tr.needs-correction-row td { border-bottom-color:#edc780; }
  .applicant-applications-table .application-action.correction-action { border-color:#ba7118; color:#fff; background:#8a5411; }
  .applicant-applications-table .application-action.correction-action:hover { border-color:#74480c; background:#74480c; }
  .applicant-correction-alert { display:flex; align-items:center; justify-content:space-between; gap:14px; margin:0 0 20px; padding:16px 18px; border:2px solid #d99427; border-left:7px solid #ba7118; border-radius:10px; color:#604312; background:#fff7e7; box-shadow:0 6px 18px rgba(116,72,12,.1); font-size:14px; line-height:1.5; }
  .applicant-correction-alert strong { font-size:15px; }
  .applicant-correction-alert a { flex:0 0 auto; color:#74480c; font-weight:800; text-decoration:underline; }
  .applicant-applications-table .application-action { display:flex; align-items:center; justify-content:center; min-height:38px; padding:8px 10px; border:1px solid #cbd9c0; border-radius:8px; color:#435d2a; background:#f0f7e9; font-size:12px; font-weight:700; line-height:1.35; text-align:center; text-decoration:none; white-space:normal; overflow-wrap:anywhere; }
  .applicant-applications-table .application-action:hover { border-color:#435d2a; color:#fff; background:#526d31; }
  @media (max-width:760px) { .applicant-applications-table-wrap { margin-inline:-4px; } }
</style></head>
<body class="admin-list-page applicant-workspace"><div class="app-shell">
  <header class="topbar"><a class="brand" href="dashboard.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>My business portal</small></span></a><div class="topbar-user"><span class="status-dot"></span><?= htmlspecialchars($_SESSION["full_name"]) ?><a class="button button-ghost" href="dashboard.php">Back to Dashboard</a><a class="button button-ghost" href="logout.php">Log out</a></div></header>
  <main class="dashboard-main">
    <section class="hero-row"><div><p class="eyebrow">PERMIT JOURNEY</p><h1>Track every application.</h1><p class="lede">Follow each permit from submission through assessment, inspection, and approval.</p></div><a class="button button-primary" href="my_businesses.php">+ Start registration</a></section>
    <?php if ($application_success_message !== ""): ?>
      <p class="message" role="status"><?= htmlspecialchars($application_success_message) ?></p>
    <?php endif; ?>
    <?php if (!empty($notifications)): ?>
      <aside class="applicant-correction-alert" role="status" style="border-color:#1f7a4f; border-left-color:#1f7a4f; background:#edfdf6; color:#14432d;">
        <div>
          <strong>Permit office notice</strong>
          <?php foreach ($notifications as $notification): ?>
            <div style="display:block; margin-top:8px;">
              <strong><?= htmlspecialchars($notification["title"]) ?>:</strong>
              <?= htmlspecialchars($notification["message"]) ?>
            </div>
          <?php endforeach; ?>
        </div>
      </aside>
    <?php endif; ?>
    <section class="metric-grid"><article class="metric-card"><span>Applications submitted</span><strong><?= $total ?></strong><small>All permit requests</small></article><article class="metric-card accent"><span>Currently in progress</span><strong><?= $active ?></strong><small>Being processed by the permit office</small></article><article class="metric-card"><span>Approved permits</span><strong><?= $approved ?></strong><small>Ready or completed</small></article></section>
    <?php if ($documents_to_correct > 0): ?>
      <aside class="applicant-correction-alert" role="alert">
        <span><strong>Action required:</strong> <?= $documents_to_correct ?> application<?= $documents_to_correct === 1 ? " needs" : "s need" ?> corrected documents before assessment can continue.</span>
        <a href="application_view.php?id=<?= $first_correction_application_id ?>#replace-corrected-documents">Fix documents</a>
      </aside>
    <?php endif; ?>
    <section class="panel" id="my-applications"><div class="panel-heading"><div><p class="eyebrow">APPLICATION STATUS</p><h2>My permit applications</h2></div><span class="live-label"><i></i> Status updates</span></div>
      <?php if ($total === 0): ?>
        <div class="business-card"><h3>Your application list is ready.</h3><p>You have not submitted a permit application yet. Choose one of your registered businesses to begin.</p><a class="button button-primary" href="my_businesses.php">Go to my businesses</a></div>
      <?php else: ?>
        <div class="applicant-applications-table-wrap">
          <table class="applicant-applications-table">
            <thead>
              <tr>
                <th scope="col">Application / permit number</th>
                <th scope="col">Business</th>
                <th scope="col">Application type</th>
                <th scope="col">Submitted</th>
                <th scope="col">Status</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($applications as $application): ?>
                <tr class="<?= $application["status"] === "needs_correction" ? "needs-correction-row" : "" ?>">
                  <td class="application-number"><?= htmlspecialchars(!empty($application["business_permit_number"]) ? $application["business_permit_number"] : $application["application_number"]) ?></td>
                  <td><?= htmlspecialchars($application["business_name"]) ?></td>
                  <td><?= htmlspecialchars(ucfirst($application["application_type"])) ?></td>
                  <td><?= htmlspecialchars($application["application_date"]) ?></td>
                  <td>
                    <div class="application-status-list">
                      <?php if ((int) $application["needs_correction"] === 1 && $application["status"] !== "needs_correction"): ?>
                        <span class="application-status needs-correction">NEEDS CORRECTION</span>
                      <?php endif; ?>
                      <?php
                        $display_status = strtolower((string) ($application["business_permit_status"] ?? $application["status"]));
                        $display_status_label = $display_status === "ready_for_pickup" ? "READY FOR PICKUP" : strtoupper(str_replace("_", " ", $display_status));
                        $display_status_class = $display_status === "ready_for_pickup" ? " ready-for-pickup" : "";
                        $display_status_class .= $application["status"] === "for_reinspection" ? " for-reinspection" : "";
                        $display_status_class .= $application["status"] === "needs_correction" ? " needs-correction" : "";
                      ?>
                      <span class="application-status<?= htmlspecialchars($display_status_class) ?>"><?= htmlspecialchars($display_status_label) ?></span>
                    </div>
                  </td>
                  <td>
                    <div class="application-actions">
                      <a class="application-action" href="application_view.php?id=<?= (int) $application["id"] ?>">View application details</a>
                      <?php if ($application["status"] === "needs_correction"): ?>
                        <a class="application-action correction-action" href="application_view.php?id=<?= (int) $application["id"] ?>#replace-corrected-documents">Fix documents now</a>
                      <?php endif; ?>
                      <?php if ((int) $application["has_assessment"] === 1): ?>
                        <a class="application-action" href="print_assessment_receipt.php?id=<?= (int) $application["id"] ?>">View / print fee assessment</a>
                      <?php endif; ?>
                      <?php if (!empty($application["business_permit_id"])): ?>
                        <a class="application-action" href="print_permit.php?id=<?= (int) $application["business_permit_id"] ?>">View / print business permit</a>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </main>
</div></body></html>
<?php $stmt->close(); ?>
