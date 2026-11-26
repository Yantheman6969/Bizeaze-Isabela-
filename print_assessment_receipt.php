<?php

session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$application_id = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$assessment_id = isset($_GET["assessment_id"]) ? max(0, (int) $_GET["assessment_id"]) : 0;
$stmt = $conn->prepare("
    SELECT
        pa.id,
        pa.application_number,
        pa.application_type,
        pa.application_date,
        b.user_id AS applicant_id,
        b.business_name,
        b.owner_name,
        b.business_type,
        b.business_address,
        b.barangay,
        b.municipality,
        a.id AS assessment_id,
        a.assessor_id,
        a.permit_fee,
        a.business_tax,
        a.other_fees,
        a.total_amount,
        a.remarks,
        a.created_at AS assessed_at,
        a.payment_status,
        a.paid_at,
        a.paid_by
    FROM permit_applications pa
    INNER JOIN businesses b ON b.id = pa.business_id
    INNER JOIN assessments a ON a.application_id = pa.id
    WHERE pa.id = ?
      AND (? = 0 OR a.id = ?)
    ORDER BY a.id DESC
    LIMIT 1
");
$stmt->bind_param("iii", $application_id, $assessment_id, $assessment_id);
$stmt->execute();
$receipt = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$receipt) {
    http_response_code(404);
    exit("No assessment is available for this application yet.");
}

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$is_applicant_owner = in_array($role, ["applicant", "user"], true)
    && (int) $receipt["applicant_id"] === (int) $_SESSION["user_id"];
$is_assessor_owner = $role === "assessor"
    && (int) $receipt["assessor_id"] === (int) $_SESSION["user_id"];
if ($role !== "admin" && !$is_applicant_owner && !$is_assessor_owner) {
    http_response_code(403);
    exit("Access denied.");
}

$_SESSION["assessment_payment_csrf"] ??= bin2hex(random_bytes(32));
$payment_message = (string) ($_SESSION["assessment_payment_message"] ?? "");
unset($_SESSION["assessment_payment_message"]);

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    if (!$is_assessor_owner) {
        http_response_code(403);
        exit("Only the assessor assigned to this assessment can record its payment status.");
    }

    $csrf_token = (string) ($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["assessment_payment_csrf"], $csrf_token)) {
        http_response_code(400);
        exit("Your session expired. Refresh the receipt and try again.");
    }

    if ($receipt["payment_status"] === "paid") {
        $_SESSION["assessment_payment_message"] = "Payment has already been recorded as paid.";
    } else {
        $payment_stmt = $conn->prepare("
            UPDATE assessments
            SET payment_status = 'paid', paid_at = CURRENT_TIMESTAMP, paid_by = ?
            WHERE id = ? AND assessor_id = ? AND payment_status = 'unpaid'
        ");
        $assessor_id = (int) $_SESSION["user_id"];
        $assessment_record_id = (int) $receipt["assessment_id"];
        $payment_stmt->bind_param("iii", $assessor_id, $assessment_record_id, $assessor_id);
        if (!$payment_stmt->execute()) {
            error_log("Assessment payment status update failed: " . $payment_stmt->error);
            $payment_stmt->close();
            http_response_code(500);
            exit("Payment status could not be updated.");
        }
        $updated = $payment_stmt->affected_rows === 1;
        $payment_stmt->close();

        if (!$updated) {
            http_response_code(409);
            exit("Payment status changed before it could be updated. Refresh the receipt and try again.");
        }
        $_SESSION["assessment_payment_message"] = "Payment marked as paid.";
    }

    header("Location: print_assessment_receipt.php?id=" . (int) $receipt["id"] . "&assessment_id=" . (int) $receipt["assessment_id"]);
    exit;
}

$money = static fn($amount): string => "PHP " . number_format((float) $amount, 2);

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Assessment Fee Receipt | <?= htmlspecialchars($receipt["application_number"]) ?></title>
    <style>
        :root { color-scheme:light; font-family:Arial,Helvetica,sans-serif; color:#20372d; }
        * { box-sizing:border-box; }
        body { margin:0; padding:36px 18px; background:linear-gradient(145deg,#edf4ea,#f7faf7 60%,#edf4ef); }
        .receipt { width:min(100%,760px); margin:0 auto; padding:0; border:1px solid rgba(115,136,104,.2); border-radius:18px; background:#fff; box-shadow:0 16px 32px rgba(39,61,36,.08); overflow:hidden; }
        .masthead { padding:26px 28px 18px; border-bottom:1px solid rgba(255,255,255,.14); background:linear-gradient(135deg,#335a26,#4e7331 55%,#657f45); color:#fff; }
        .brand { margin:0; color:#edf9d9; font-size:12px; font-weight:800; letter-spacing:.16em; text-transform:uppercase; }
        h1 { margin:18px 0 6px; color:#fff; font-size:28px; }
        .subtitle { margin:0; color:#edf4df; font-size:14px; }
        .receipt-status { display:inline-flex; align-items:center; margin-top:16px; padding:8px 12px; border-radius:999px; color:#40572c; background:#f5d372; font-size:11px; font-weight:800; letter-spacing:.05em; }
        .receipt-body { padding:24px 28px 28px; }
        .receipt-overview { display:grid; grid-template-columns:120px minmax(0,1fr); gap:18px; align-items:start; }
        .seal-block { display:flex; flex-direction:column; align-items:center; justify-content:center; min-height:140px; padding:18px 10px; border:1px solid #e2d0a0; border-radius:16px; background:linear-gradient(180deg,#fffdf7,#f8f2dd); text-align:center; }
        .seal { display:flex; align-items:center; justify-content:center; width:88px; height:88px; border:3px solid #d0ad57; border-radius:50%; color:#45662d; background:#fff; font-size:18px; font-weight:800; letter-spacing:.08em; }
        .seal-caption { margin-top:10px; color:#6d7b5f; font-size:10px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
        .meta { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px 20px; margin:0; }
        .meta div { min-width:0; padding:10px 0; border-bottom:1px solid #edf1e9; }
        .meta dt { margin-bottom:4px; color:#73807a; font-size:10px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
        .meta dd { margin:0; color:#1c332d; font-size:14px; font-weight:600; overflow-wrap:anywhere; }
        .watchlist { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px 20px; margin:0; }
        .watchlist-item { display:flex; flex-direction:column; gap:4px; padding:10px 0; border-bottom:1px solid #edf1e9; }
        .watchlist-item label { color:#73807a; font-size:10px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
        .watchlist-item span { color:#1c332d; font-size:14px; font-weight:600; }
        .status-badge { display:inline-flex; align-items:center; padding:7px 10px; border-radius:999px; background:#fef1bf; color:#51431d; border:1px solid #ebd289; font-size:11px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; }
        .fee-table-wrap { margin-top:24px; border:1px solid #e1e8dc; border-radius:12px; overflow:hidden; background:#fbfdfb; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:13px 14px; border-bottom:1px solid #e7ede4; text-align:left; font-size:13px; }
        th { color:#435d2a; background:#f3f7ef; font-size:10px; letter-spacing:.07em; text-transform:uppercase; }
        td:last-child, th:last-child { text-align:right; white-space:nowrap; }
        tbody tr:last-child td { border-bottom:0; }
        .total-row td { border-top:2px solid #557a3d; border-bottom:0; color:#1c332d; font-size:16px; font-weight:800; }
        .remarks { margin:22px 0 0; padding:14px 16px; border-left:4px solid #d4aa4d; border-radius:0 10px 10px 0; color:#52645b; background:#fff9e7; font-size:13px; line-height:1.55; }
        .remarks strong { color:#3c4f2d; }
        .notice { margin:22px 0 0; color:#607168; font-size:11px; line-height:1.6; }
        .receipt-signatures { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:18px; margin-top:28px; padding-top:18px; border-top:1px solid #e7ebdf; }
        .signature-block { display:flex; flex-direction:column; gap:10px; color:#617067; font-size:11px; }
        .signature-line { height:1px; background:linear-gradient(90deg,#c2b88c,#d1bc74 28%,#d9d4bf); }
        .signature-block small { letter-spacing:.08em; text-transform:uppercase; }
        .print-actions { display:flex; justify-content:space-between; gap:10px; width:min(100%,760px); margin:0 auto 16px; }
        .print-actions form { display:inline-flex; margin:0; }
        .print-actions a, .print-actions button { display:inline-flex; min-height:42px; align-items:center; justify-content:center; padding:0 15px; border:1px solid #cbd9c0; border-radius:10px; color:#435d2a; background:#fff; cursor:pointer; font:700 13px Arial,Helvetica,sans-serif; text-decoration:none; }
        .print-actions button { border-color:#526d31; color:#fff; background:#526d31; }
        .print-actions .paid-button { border-color:#365b2d; color:#fff; background:#365b2d; }
        .payment-message { width:min(100%,760px); margin:0 auto 12px; padding:11px 14px; border-radius:9px; color:#31532b; background:#e8f3df; font-size:13px; font-weight:700; }
        .receipt-status.is-paid { color:#fff; background:#365b2d; }
        .payment-recorded { margin:16px 0 0; color:#52645b; font-size:12px; }
        @media(max-width:560px) { body { padding:14px 10px; } .masthead { padding:22px 20px 18px; } .receipt-body { padding:20px; } .meta { grid-template-columns:1fr; gap:14px; } h1 { font-size:24px; } .receipt-overview { grid-template-columns:1fr; } }
        @media print { body { padding:0; background:#fff; } .receipt { width:100%; border-radius:0; box-shadow:none; border-color:#9aa992; } .print-actions { display:none; } }
    </style>
</head>
<body>
    <?php if ($payment_message !== ""): ?>
        <p class="payment-message" role="status"><?= htmlspecialchars($payment_message) ?></p>
    <?php endif; ?>
    <nav class="print-actions" aria-label="Receipt actions">
        <a href="<?= $role === "assessor" ? "assessor_applications.php" : ($role === "admin" ? "admin_applications.php" : "my_applications.php") ?>">Back to Applications</a>
        <?php if ($is_assessor_owner && $receipt["payment_status"] !== "paid"): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["assessment_payment_csrf"]) ?>">
                <button class="paid-button" type="submit">Mark as paid</button>
            </form>
        <?php endif; ?>
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </nav>
    <main class="receipt">
        <header class="masthead">
            <p class="brand">BIZEASE ISABELA</p>
            <h1>Assessment Fee Receipt</h1>
            <p class="subtitle">Business permit application fee breakdown</p>
            <span class="receipt-status<?= $receipt["payment_status"] === "paid" ? " is-paid" : "" ?>"><?= $receipt["payment_status"] === "paid" ? "ASSESSED · PAID" : "ASSESSED · UNPAID" ?></span>
        </header>

        <div class="receipt-body">
            <div class="receipt-overview">
                <div class="seal-block">
                    <div class="seal">MOI</div>
                    <div class="seal-caption">Municipality</div>
                </div>

                <div class="watchlist" aria-label="Application summary">
                    <div class="watchlist-item"><label>Application number</label><span><?= htmlspecialchars($receipt["application_number"]) ?></span></div>
                    <div class="watchlist-item"><label>Business</label><span><?= htmlspecialchars($receipt["business_name"]) ?></span></div>
                    <div class="watchlist-item"><label>Application type</label><span><?= htmlspecialchars(ucfirst($receipt["application_type"])) ?></span></div>
                    <div class="watchlist-item"><label>Submitted</label><span><?= htmlspecialchars($receipt["assessed_at"]) ?></span></div>
                    <?php if ($receipt["payment_status"] === "paid"): ?>
                        <div class="watchlist-item"><label>Payment recorded</label><span><?= htmlspecialchars($receipt["paid_at"]) ?></span></div>
                    <?php endif; ?>
                    <div class="watchlist-item" style="grid-column:1 / -1;"><label>Status</label><span class="status-badge">For inspection table</span></div>
                </div>
            </div>

            <div class="fee-table-wrap">
                <table>
                    <thead><tr><th scope="col">Fee description</th><th scope="col">Assessed amount</th></tr></thead>
                    <tbody>
                        <tr><td>Permit Fee</td><td><?= $money($receipt["permit_fee"]) ?></td></tr>
                        <tr><td>Business Tax</td><td><?= $money($receipt["business_tax"]) ?></td></tr>
                        <tr><td>Other Fees</td><td><?= $money($receipt["other_fees"]) ?></td></tr>
                        <tr class="total-row"><td>Total assessed</td><td><?= $money($receipt["total_amount"]) ?></td></tr>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($receipt["remarks"])): ?>
                <p class="remarks"><strong>Assessor remarks:</strong><br><?= nl2br(htmlspecialchars($receipt["remarks"])) ?></p>
            <?php else: ?>
                <p class="remarks"><strong>Assessor remarks:</strong><br>None</p>
            <?php endif; ?>
            <?php if ($receipt["payment_status"] === "paid"): ?>
                <p class="payment-recorded">Payment status recorded by the assessor assigned to this application. Use this assessment statement together with any official BPLO payment receipt.</p>
            <?php else: ?>
                <p class="notice">Payment has not been recorded as paid in BIZEASE. Follow BPLO payment instructions and return to the assigned assessor to have payment recorded after it is received.</p>
            <?php endif; ?>

            <div class="receipt-signatures" aria-label="Approval signatures">
                <div class="signature-block"><div class="signature-line"></div><small>Assessor</small></div>
                <div class="signature-block"><div class="signature-line"></div><small>Municipal Treasurer</small></div>
                <div class="signature-block"><div class="signature-line"></div><small>Approved by</small></div>
            </div>
        </div>
    </main>
</body>
</html>
