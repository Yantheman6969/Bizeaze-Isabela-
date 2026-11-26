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

$admin_id = $_SESSION["user_id"];

$application_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;

$message = "";


/*
|--------------------------------------------------------------------------
| Get application
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("

    SELECT

        permit_applications.id,
        permit_applications.application_number,
        permit_applications.application_type,
        permit_applications.application_date,
        permit_applications.status,
        permit_applications.remarks,

        businesses.business_name,
        businesses.owner_name,
        businesses.business_type,
        businesses.business_address,
        businesses.barangay,
        businesses.municipality

    FROM permit_applications

    INNER JOIN businesses
        ON permit_applications.business_id = businesses.id

    WHERE permit_applications.id = ?

");

$stmt->bind_param(
    "i",
    $application_id
);

$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    die("Application not found.");
}

$application = $result->fetch_assoc();

$stmt->close();


/*
|--------------------------------------------------------------------------
| Get latest assessment
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("

    SELECT

        assessments.*,

        users.full_name AS assessor_name

    FROM assessments

    INNER JOIN users
        ON assessments.assessor_id = users.id

    WHERE assessments.application_id = ?

    ORDER BY assessments.id DESC

    LIMIT 1

");

$stmt->bind_param(
    "i",
    $application_id
);

$stmt->execute();

$assessment_result = $stmt->get_result();

$assessment =
    $assessment_result->fetch_assoc();

$stmt->close();


/*
|--------------------------------------------------------------------------
| Get latest inspection
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("

    SELECT

        inspections.*,

        users.full_name AS inspector_name

    FROM inspections

    INNER JOIN users
        ON inspections.inspector_id = users.id

    WHERE inspections.application_id = ?

    ORDER BY inspections.id DESC

    LIMIT 1

");

$stmt->bind_param(
    "i",
    $application_id
);

$stmt->execute();

$inspection_result = $stmt->get_result();

$inspection =
    $inspection_result->fetch_assoc();

$stmt->close();


/*
|--------------------------------------------------------------------------
| Approve / Reject
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $decision = $_POST["decision"];

    $remarks = trim(
        $_POST["remarks"]
    );


    if ($decision === "approve") {

        /*
        |--------------------------------------------------------------------------
        | Generate permit number
        |--------------------------------------------------------------------------
        */

        $permit_number =
            "BP-" .
            date("Y") .
            "-" .
            random_int(100000, 999999);


        $issue_date =
            date("Y-m-d");


        /*
        |--------------------------------------------------------------------------
        | Example validity:
        | 1 year
        |--------------------------------------------------------------------------
        */

        $expiry_date =
            date(
                "Y-m-d",
                strtotime("+1 year")
            );


        /*
        |--------------------------------------------------------------------------
        | Create permit
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("

            INSERT INTO business_permits

            (
                application_id,
                permit_number,
                issue_date,
                expiry_date,
                status,
                approved_by
            )

            VALUES
            (?, ?, ?, ?, 'ready_for_pickup', ?)

        ");

        $stmt->bind_param(
            "isssi",
            $application_id,
            $permit_number,
            $issue_date,
            $expiry_date,
            $admin_id
        );


        if (!$stmt->execute()) {

            die(
                "Error creating permit: "
                . $stmt->error
            );

        }

        $stmt->close();


        /*
        |--------------------------------------------------------------------------
        | Update application
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("

            UPDATE permit_applications

            SET
                status = 'approved',
                remarks = ?

            WHERE id = ?

        ");

        $stmt->bind_param(
            "si",
            $remarks,
            $application_id
        );

        $stmt->execute();

        $stmt->close();

        $permit_id = $conn->insert_id;

        $owner_stmt = $conn->prepare("
            SELECT b.user_id
            FROM permit_applications pa
            INNER JOIN businesses b
                ON b.id = pa.business_id
            WHERE pa.id = ?
        ");
        $owner_stmt->bind_param("i", $application_id);
        $owner_stmt->execute();
        $owner_result = $owner_stmt->get_result()->fetch_assoc();
        $owner_stmt->close();

        if ($owner_result && !empty($owner_result["user_id"])) {
            $notification_stmt = $conn->prepare("
                INSERT INTO user_notifications
                (user_id, related_application_id, related_permit_id, title, message, type)
                VALUES (?, ?, ?, 'Permit ready for pickup', 'Your business permit is ready for pickup at the LGU office. Please bring your valid ID and the permit reference when you collect it.', 'success')
            ");
            $notification_stmt->bind_param("iii", $owner_result["user_id"], $application_id, $permit_id);
            $notification_stmt->execute();
            $notification_stmt->close();
        }

        $message =
            "Application approved successfully. " .
            "Permit Number: " .
            $permit_number .
            ". The user has been notified that the permit is ready for pickup.";


    } elseif ($decision === "reject") {


        /*
        |--------------------------------------------------------------------------
        | Reject application
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("

            UPDATE permit_applications

            SET
                status = 'rejected',
                remarks = ?

            WHERE id = ?

        ");

        $stmt->bind_param(
            "si",
            $remarks,
            $application_id
        );

        $stmt->execute();

        $stmt->close();


        $message =
            "Application rejected.";

    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Review Application - BIZEASE
    </title>

    <link rel="stylesheet"
          href="style.css?v=20260924">

</head>

<body class="admin-review-page">

<div class="container review-layout">

    <section class="review-hero">
        <div><p class="eyebrow">FINAL REVIEW DESK</p><h1>Application review</h1><p>Verify the assessment and inspection records before issuing a final decision.</p></div>
        <div class="review-code"><?= htmlspecialchars($application["application_number"]) ?></div>
    </section>


    <?php if ($message !== ""): ?>

        <p class="message">

            <?= htmlspecialchars($message) ?>

        </p>

    <?php endif; ?>


    <hr>


    <h3 class="review-section-title">
        Application

        <?= htmlspecialchars(
            $application["application_number"]
        ) ?>

    </h3>


    <p>

        <strong>
            Business:
        </strong><br>

        <?= htmlspecialchars(
            $application["business_name"]
        ) ?>

    </p>


    <p>

        <strong>
            Owner:
        </strong><br>

        <?= htmlspecialchars(
            $application["owner_name"]
        ) ?>

    </p>


    <p>

        <strong>
            Business Type:
        </strong><br>

        <?= htmlspecialchars(
            $application["business_type"]
        ) ?>

    </p>


    <p>

        <strong>
            Address:
        </strong><br>

        <?= htmlspecialchars(
            $application["business_address"]
        ) ?>,

        <?= htmlspecialchars(
            $application["barangay"]
        ) ?>,

        <?= htmlspecialchars(
            $application["municipality"]
        ) ?>

    </p>


    <hr>


    <h3 class="review-section-title">
        Assessment
    </h3>


    <?php if ($assessment): ?>


        <p>

            <strong>
                Assessor:
            </strong>

            <?= htmlspecialchars(
                $assessment["assessor_name"]
            ) ?>

        </p>


        <p>

            Permit Fee:

            ₱<?= number_format(
                $assessment["permit_fee"],
                2
            ) ?>

        </p>


        <p>

            Business Tax:

            ₱<?= number_format(
                $assessment["business_tax"],
                2
            ) ?>

        </p>


        <p>

            Other Fees:

            ₱<?= number_format(
                $assessment["other_fees"],
                2
            ) ?>

        </p>


        <p>

            <strong>

                Total:

                ₱<?= number_format(
                    $assessment["total_amount"],
                    2
                ) ?>

            </strong>

        </p>


        <p>

            Remarks:

            <?= htmlspecialchars(
                $assessment["remarks"]
            ) ?>

        </p>


    <?php else: ?>

        <p>
            No assessment record found.
        </p>

    <?php endif; ?>


    <hr>


    <h3 class="review-section-title">
        Inspection
    </h3>


    <?php if ($inspection): ?>


        <p>

            <strong>
                Inspector:
            </strong>

            <?= htmlspecialchars(
                $inspection["inspector_name"]
            ) ?>

        </p>


        <p>

            <strong>
                Result:
            </strong>

            <?= htmlspecialchars(
                strtoupper(
                    str_replace(
                        "_",
                        " ",
                        $inspection[
                            "compliance_status"
                        ]
                    )
                )
            ) ?>

        </p>


        <p>

            <strong>
                Findings:
            </strong><br>

            <?= nl2br(
                htmlspecialchars(
                    $inspection["findings"]
                )
            ) ?>

        </p>


        <p>

            <strong>
                Remarks:
            </strong><br>

            <?= nl2br(
                htmlspecialchars(
                    $inspection["remarks"]
                )
            ) ?>

        </p>


    <?php else: ?>

        <p>
    This application cannot be approved yet.
    The inspection must be passed before final approval.
</p>

    <?php endif; ?>


    <hr>


    <?php if (
    $application["status"] === "under_review"
    &&
    $inspection
    &&
    $inspection["compliance_status"] === "passed"
): ?>


        <h3>
            <span class="review-section-title">Final Decision</span>
        </h3>


        <form method="POST">


            <label>
                Remarks / Decision Notes
            </label>


            <textarea
                name="remarks"
                rows="5"
                required
            ></textarea>


            <br><br>


            <button
                type="submit"
                name="decision"
                value="approve"
            >

                ✅ Approve Application

            </button>


            <button
                type="submit"
                name="decision"
                value="reject"
            >

                ❌ Reject Application

            </button>


        </form>


    <?php else: ?>


        <p>

            This application has already been processed.

        </p>


    <?php endif; ?>


    <br>


    <a href="admin_applications.php">

        ← Back to Applications

    </a>

</div>

</body>

</html>
