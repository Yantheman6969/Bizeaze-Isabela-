<?php

session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

require_once "db.php";

$message = "";
if (isset($_SESSION["registration_success_message"])) {
    $message = (string) $_SESSION["registration_success_message"];
    unset($_SESSION["registration_success_message"]);
}

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {

        $login_identifier = trim((string) ($_POST["username"] ?? ""));
        $password = (string) ($_POST["password"] ?? "");

    $stmt = $conn->prepare(
        "SELECT id, full_name, username, password_hash, role
         FROM users
            WHERE username = ? OR email = ?"
    );

        $email_identifier = $login_identifier;
        $stmt->bind_param("ss", $login_identifier, $email_identifier);

    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows == 1) {

        $user = $result->fetch_assoc();

        if (password_verify($password, $user["password_hash"])) {

            $_SESSION["user_id"] = $user["id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["role"] = $user["role"];

            $role_dashboards = [
                "assessor" => "assessor_dashboard.php",
                "inspector" => "inspector_dashboard.php",
                "admin" => "admin_dashboard.php",
            ];

            $dashboard = $role_dashboards[$user["role"]] ?? "dashboard.php";
            if (in_array($user["role"], ["applicant", "user"], true)) {
                $applicant_id = (int) $user["id"];
                $correction_stmt = $conn->prepare("
                    SELECT 1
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
                    LIMIT 1
                ");
                $correction_stmt->bind_param("i", $applicant_id);
                $correction_stmt->execute();
                $has_corrections = $correction_stmt->get_result()->num_rows > 0;
                $correction_stmt->close();
                if ($has_corrections) {
                    $dashboard = "my_applications.php";
                }
            }

            header("Location: " . $dashboard);
            exit;

        } else {

            $message = "Invalid username or password.";

        }

    } else {

        $message = "Invalid username or password.";

    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Secure access to the BIZEASE Isabela business permit portal.">
    <title>Sign in | BIZEASE Isabela</title>
    <link rel="stylesheet" href="login.css?v=20260929">
</head>

<body class="login-page login-split-page">
    <main class="login-wrapper">
        <aside class="login-brand-panel">
            <a class="brand" href="index.php">
                <span class="brand-mark">B</span>
                <span><strong>BIZEASE</strong><small>Isabela business portal</small></span>
            </a>
            <div class="login-brand-copy">
                <p class="login-brand-eyebrow">BUSINESS PERMITS, MADE SIMPLE</p>
                <h1>Build your business profile with confidence.</h1>
                <p>Sign in to manage permit applications, track updates, and keep your business moving forward.</p>
                <blockquote>“Every strong community starts with local businesses.”</blockquote>
            </div>
            <p class="login-brand-footer">Municipality of Isabela · Negros Occidental</p>
        </aside>

        <section class="form-card" aria-labelledby="login-heading">
            <div class="login-auth-stack">
                <div class="login-card">
                    <a class="login-brand" href="index.php">BIZEASE <span>ISABELA</span></a>
                    <p class="form-kicker">Welcome back</p>
                    <h2 id="login-heading">Sign In</h2>
                    <p class="form-subtitle">Enter your account details to continue.</p>

                    <?php if ($message != ""): ?>
                        <div class="alert" role="alert">
                            <?= htmlspecialchars($message) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" class="login-form" autocomplete="on">
                        <div class="field-group">
                            <label for="username">Username or email address</label>
                                <input id="username" type="text" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Enter your username or email" required autofocus>
                        </div>

                        <div class="field-group">
                            <div class="label-row">
                                <label for="password">Password</label>
                            </div>
                            <div class="password-field">
                                <input id="password" type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required>
                                <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false">Show</button>
                            </div>
                        </div>

                        <button class="submit-button" type="submit">Sign in <span aria-hidden="true">→</span></button>
                    </form>

                    <p class="security-note">Secure access to BIZEASE Isabela.</p>
                </div>

                <aside class="login-signup" aria-label="Create an applicant account">
                    <div>
                        <p>New to BIZEASE?</p>
                        <span>Create an applicant account.</span>
                    </div>
                    <a href="register.php?show_privacy=1">Sign up <span aria-hidden="true">→</span></a>
                </aside>
                <p class="login-privacy-note"><strong>Privacy notice:</strong> Your personal information is handled in accordance with the Data Privacy Act of 2012 (RA 10173) and used to manage your business permit application.</p>
            </div>
        </section>
    </main>

    <script>
        const passwordInput = document.getElementById('password');
        const passwordToggle = document.querySelector('.password-toggle');

        passwordToggle.addEventListener('click', () => {
            const isVisible = passwordInput.type === 'text';
            passwordInput.type = isVisible ? 'password' : 'text';
            passwordToggle.textContent = isVisible ? 'Show' : 'Hide';
            passwordToggle.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
            passwordToggle.setAttribute('aria-pressed', String(!isVisible));
        });

    </script>
</body>
</html>
