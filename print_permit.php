<?php

session_start();

require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    die("Please login first.");
}

$permit_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;


$stmt = $conn->prepare("

    SELECT

        business_permits.permit_number,
        business_permits.issue_date,
        business_permits.expiry_date,
        business_permits.status,
        business_permits.print_title,
        business_permits.print_subtitle,
        business_permits.print_intro,
        business_permits.print_footer,
        business_permits.print_office_name,

        businesses.business_name,
        businesses.owner_name,
        businesses.business_type,
        businesses.business_address,
        businesses.barangay,
        businesses.municipality,
        businesses.user_id AS applicant_id,

        permit_applications.application_number

    FROM business_permits

    INNER JOIN permit_applications
        ON business_permits.application_id
        = permit_applications.id

    INNER JOIN businesses
        ON permit_applications.business_id
        = businesses.id

    WHERE business_permits.id = ?

");

$stmt->bind_param(
    "i",
    $permit_id
);

$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    die("Permit not found.");
}

$permit = $result->fetch_assoc();

$stmt->close();

$permit_title = trim((string) ($permit["print_title"] ?? "")) ?: "Business Permit";
$permit_subtitle = trim((string) ($permit["print_subtitle"] ?? "")) ?: "Permission to operate a business within Isabela";
$permit_intro = trim((string) ($permit["print_intro"] ?? "")) ?: "This permit is issued to {{business_name}} under the ownership of {{owner_name}}, subject to applicable local requirements.";
$permit_footer = trim((string) ($permit["print_footer"] ?? "")) ?: "BIZEASE ISABELA • BUSINESS PERMIT";
$permit_office_name = trim((string) ($permit["print_office_name"] ?? "")) ?: "BIZEASE Isabela";

$permit_intro = strtr($permit_intro, [
    "{{business_name}}" => $permit["business_name"],
    "{{owner_name}}" => $permit["owner_name"],
    "{{permit_number}}" => $permit["permit_number"],
    "{{issue_date}}" => $permit["issue_date"],
    "{{expiry_date}}" => $permit["expiry_date"],
    "{{business_type}}" => $permit["business_type"],
    "{{business_address}}" => $permit["business_address"],
]);

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$is_applicant_owner = in_array($role, ["applicant", "user"], true)
    && (int) $permit["applicant_id"] === (int) $_SESSION["user_id"];
if ($role !== "admin" && !$is_applicant_owner) {
    http_response_code(403);
    exit("Access denied.");
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <title>
        Business Permit
    </title>

    <style>
        :root {
            color-scheme: light;
            --ink: #203a31;
            --green: #285b46;
            --red: #994b43;
            --gold: #b88c3d;
            --muted: #68746e;
            --rule: #d8ded5;
            --paper: #fffefa;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 34px 18px;
            color: var(--ink);
            background: #e9ece7;
            font-family: Georgia, "Times New Roman", serif;
        }

        .permit {
            position: relative;
            width: min(100%, 780px);
            min-height: 990px;
            margin: 0 auto;
            padding: 58px 66px 52px;
            overflow: hidden;
            border: 1px solid #a9b5aa;
            outline: 5px solid var(--paper);
            background: var(--paper);
            box-shadow: 0 18px 48px rgba(32, 58, 49, .14);
            text-align: center;
        }

        .permit::before {
            position: absolute;
            inset: 12px;
            border: 1px solid #d2d8ce;
            content: "";
            pointer-events: none;
        }

        .permit::after {
            position: absolute;
            right: -54px;
            bottom: 65px;
            color: rgba(40, 91, 70, .035);
            content: "B";
            font-size: 330px;
            font-weight: 700;
            line-height: 1;
            pointer-events: none;
        }

        .permit-header, .permit-title, .permit-number, .permit-copy, .details, .signature, .permit-footer {
            position: relative;
            z-index: 1;
        }

        .permit-header { padding-bottom: 23px; }
        .brand-mark {
            display: grid;
            width: 56px;
            height: 56px;
            margin: 0 auto 13px;
            place-items: center;
            border: 1px solid var(--gold);
            border-radius: 50%;
            color: var(--green);
            font-size: 25px;
            font-weight: 700;
        }
        .jurisdiction {
            margin: 0 0 7px;
            color: var(--muted);
            font-family: Arial, sans-serif;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 2px;
            text-transform: uppercase;
        }
        .brand-name {
            margin: 0;
            color: var(--green);
            font-size: 19px;
            letter-spacing: 1px;
        }
        .header-rule {
            width: 100%;
            height: 1px;
            margin-top: 24px;
            background: linear-gradient(90deg, transparent, var(--gold), transparent);
        }
        .permit-title { padding-top: 24px; }
        .permit-title .eyebrow {
            margin: 0 0 9px;
            color: var(--red);
            font-family: Arial, sans-serif;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 3px;
            text-transform: uppercase;
        }
        .permit-title h1 {
            margin: 0;
            color: var(--ink);
            font-size: 34px;
            font-weight: 500;
            letter-spacing: 1px;
        }
        .permit-title .subtitle {
            margin: 9px 0 0;
            color: var(--muted);
            font-family: Arial, sans-serif;
            font-size: 12px;
        }
        .permit-number {
            width: fit-content;
            min-width: 265px;
            margin: 27px auto 23px;
            padding: 12px 25px 13px;
            border-top: 1px solid var(--gold);
            border-bottom: 1px solid var(--gold);
        }
        .permit-number-label {
            display: block;
            margin-bottom: 5px;
            color: var(--muted);
            font-family: Arial, sans-serif;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 2px;
            text-transform: uppercase;
        }
        .permit-number strong {
            color: var(--green);
            font-family: Arial, sans-serif;
            font-size: 22px;
            letter-spacing: 1px;
        }
        .permit-copy {
            max-width: 520px;
            margin: 0 auto 23px;
            color: #58645e;
            font-size: 14px;
            line-height: 1.7;
        }
        .business-name {
            display: block;
            margin-top: 3px;
            color: var(--ink);
            font-size: 24px;
            font-weight: 700;
        }
        .details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            margin-top: 23px;
            border-top: 1px solid var(--rule);
            border-left: 1px solid var(--rule);
            text-align: left;
        }
        .detail {
            min-width: 0;
            min-height: 76px;
            padding: 14px 17px;
            border-right: 1px solid var(--rule);
            border-bottom: 1px solid var(--rule);
        }
        .detail.wide { grid-column: 1 / -1; }
        .detail dt {
            margin-bottom: 6px;
            color: var(--muted);
            font-family: Arial, sans-serif;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1.3px;
            text-transform: uppercase;
        }
        .detail dd {
            margin: 0;
            color: var(--ink);
            font-family: Arial, sans-serif;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }
        .validity {
            display: flex;
            justify-content: center;
            gap: 52px;
            margin: 22px 0 0;
            padding: 13px 10px;
            border: 1px solid #d9e2d8;
            background: #f4f7f1;
            font-family: Arial, sans-serif;
        }
        .validity span { display: block; color: var(--muted); font-size: 9px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; }
        .validity strong { display: block; margin-top: 5px; color: var(--green); font-size: 13px; }
        .signature { width: 250px; margin: 49px 0 0 auto; font-family: Arial, sans-serif; }
        .signature-line { height: 1px; margin-bottom: 9px; background: #607067; }
        .signature strong { display: block; color: var(--ink); font-size: 11px; }
        .signature span { display: block; margin-top: 4px; color: var(--muted); font-size: 9px; }
        .permit-footer {
            margin-top: 34px;
            padding-top: 12px;
            border-top: 1px solid var(--rule);
            color: var(--muted);
            font-family: Arial, sans-serif;
            font-size: 9px;
            letter-spacing: .5px;
        }
        .print-button { margin: 24px auto 0; text-align: center; }
        .print-button button {
            padding: 11px 18px;
            border: 0;
            border-radius: 4px;
            color: white;
            background: var(--green);
            cursor: pointer;
            font: 700 13px Arial, sans-serif;
        }
        .print-button button:hover { background: #1d4535; }

        @media (max-width: 600px) {
            body { padding: 15px 10px; }
            .permit { min-height: 0; padding: 42px 28px; }
            .permit-title h1 { font-size: 28px; }
            .permit-number strong { font-size: 19px; }
            .details { grid-template-columns: 1fr; }
            .detail.wide { grid-column: auto; }
            .validity { gap: 20px; }
            .signature { max-width: 100%; margin-top: 42px; }
        }

        @page { size: A4 portrait; margin: 12mm; }
        @media print {
            body { padding: 0; background: #fff; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .permit { width: 100%; min-height: 0; padding: 38px 48px 35px; border-color: #a9b5aa; outline: 0; box-shadow: none; }
            .permit::after { right: -35px; bottom: 25px; font-size: 260px; }
            .print-button { display: none; }
        }
    </style>

</head>

<body>

<main class="permit">
    <header class="permit-header">
        <div class="brand-mark" aria-hidden="true">B</div>
        <p class="jurisdiction"><?= htmlspecialchars($permit_office_name) ?></p>
        <p class="brand-name">Business Permits and Licensing</p>
        <div class="header-rule"></div>
    </header>

    <section class="permit-title">
        <p class="eyebrow">Official Authorization</p>
        <h1><?= htmlspecialchars($permit_title) ?></h1>
        <p class="subtitle"><?= htmlspecialchars($permit_subtitle) ?></p>
    </section>

    <div class="permit-number">
        <span class="permit-number-label">Permit Number</span>
        <strong><?= htmlspecialchars($permit["permit_number"]) ?></strong>
    </div>

    <p class="permit-copy">
        <?= nl2br(htmlspecialchars($permit_intro)) ?>
    </p>

    <dl class="details">
        <div class="detail">
            <dt>Business Type</dt>
            <dd><?= htmlspecialchars($permit["business_type"]) ?></dd>
        </div>
        <div class="detail">
            <dt>Owner</dt>
            <dd><?= htmlspecialchars($permit["owner_name"]) ?></dd>
        </div>
        <div class="detail wide">
            <dt>Business Address</dt>
            <dd><?= htmlspecialchars($permit["business_address"]) ?></dd>
        </div>
        <div class="detail">
            <dt>Barangay</dt>
            <dd><?= htmlspecialchars($permit["barangay"]) ?></dd>
        </div>
        <div class="detail">
            <dt>Municipality</dt>
            <dd><?= htmlspecialchars($permit["municipality"]) ?></dd>
        </div>
    </dl>

    <div class="validity">
        <div><span>Valid From</span><strong><?= htmlspecialchars($permit["issue_date"]) ?></strong></div>
        <div><span>Valid Until</span><strong><?= htmlspecialchars($permit["expiry_date"]) ?></strong></div>
    </div>

    <div class="signature">
        <div class="signature-line"></div>
        <strong>Authorized Approving Officer</strong>
        <span><?= htmlspecialchars($permit_office_name) ?></span>
    </div>

    <footer class="permit-footer"><?= htmlspecialchars($permit_footer) ?></footer>

    <div class="print-button">
        <button type="button" onclick="window.print()">Print Business Permit</button>
    </div>
</main>

</body>

</html>