<?php

session_start();

require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if ($_SESSION["role"] !== "admin") {
    die("Access denied. Administrator account required.");
}

header("Location: dashboard.php");
exit;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Administrator Dashboard - BIZEASE
    </title>

    <link rel="stylesheet"
          href="style.css">

</head>

<body>

<div class="container">

    <h1>BIZEASE_Isabela</h1>

    <h2>Administrator Dashboard</h2>

    <p>
        Welcome,
        <strong>
            <?= htmlspecialchars($_SESSION["full_name"]) ?>
        </strong>
    </p>

    <hr>

    <p>
        <a href="admin_applications.php">
            📋 Permit Applications
        </a>
    </p>

    <p>
        <a href="admin_permits.php">
            📄 Issued Business Permits
        </a>
    </p>

    <p>
        <a href="logout.php">
            🚪 Logout
        </a>
    </p>

</div>

</body>

</html>