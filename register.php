<?php

session_start();
require_once "db.php";

$message = "";
$show_privacy_notice = ($_GET["show_privacy"] ?? "") === "1";
$registration_succeeded = false;
$full_name = "";
$username = "";
$email = "";
$password = "";
$confirm_password = "";

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {

    $full_name = trim((string) ($_POST["full_name"] ?? ""));
    $username = trim((string) ($_POST["username"] ?? ""));
    $email = trim((string) ($_POST["email"] ?? ""));
    $password = (string) ($_POST["password"] ?? "");
    $confirm_password = (string) ($_POST["confirm_password"] ?? "");

    if ($full_name === "" || $username === "" || $email === "" || $password === "" || $confirm_password === "") {

        $message = "Please complete all fields.";

    } elseif ($password !== $confirm_password) {

        $message = "The passwords do not match.";

    } elseif (strlen($password) < 8
        || preg_match('/[A-Z]/', $password) !== 1
        || preg_match('/[a-z]/', $password) !== 1
        || preg_match('/[0-9]/', $password) !== 1
        || preg_match('/[^A-Za-z0-9]/', $password) !== 1) {

        $message = "Choose a password with at least 8 characters, including uppercase and lowercase letters, a number, and a symbol.";

    } else {

        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare(
            "INSERT INTO users (full_name, username, email, password_hash)
             VALUES (?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "ssss",
            $full_name,
            $username,
            $email,
            $hashed_password
        );

        if ($stmt->execute()) {

            $_SESSION["registration_success_message"] = "Account created successfully. Sign in with your new account.";
            $registration_succeeded = true;

        } else {

            $message = "Username or email may already exist.";

        }

        $stmt->close();

        if ($registration_succeeded) {
            header("Location: login.php");
            exit;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>

    <title>BIZEASE - Registration</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css?v=20261003">

</head>

<body class="signup-page">

<main class="signup-layout">
    <section class="signup-intro">
        <a class="brand" href="index.php"><span class="brand-mark">B</span><span><strong>BIZEASE</strong><small>Isabela business portal</small></span></a>
        <div><p class="eyebrow">START YOUR BUSINESS JOURNEY</p><h1>Build your business profile with confidence.</h1><p>Create an applicant account to register a business, submit permit applications, and follow every step of the process.</p></div>
        <div class="signup-points"><span>✓ Register your business</span><span>✓ Save your business location</span><span>✓ Track permit updates</span></div>
    </section>
    <section class="signup-panel"><div class="signup-card">
    <p class="eyebrow">NEW APPLICANT ACCOUNT</p>
    <h2>Create your account</h2>
    <p class="signup-copy">Use your details to set up a secure applicant profile.</p>

    <?php if ($message != ""): ?>
        <p class="message signup-error" role="alert">
            <?= htmlspecialchars($message) ?>
        </p>
    <?php endif; ?>

    <form method="POST" class="signup-form" autocomplete="on">

        <label for="full_name">Full name</label>
        <input
            id="full_name"
            type="text"
            name="full_name"
            value="<?= htmlspecialchars($full_name) ?>"
            placeholder="e.g. Maria Santos"
            autocomplete="name"
            required
        >

        <label for="username">Username</label>
        <input
            id="username"
            type="text"
            name="username"
            value="<?= htmlspecialchars($username) ?>"
            placeholder="Choose a username"
            autocomplete="username"
            required
        >

        <label for="email">Email address</label>
        <input
            id="email"
            type="email"
            name="email"
            value="<?= htmlspecialchars($email) ?>"
            placeholder="you@example.com"
            autocomplete="email"
            required
        >

        <label for="password">Password</label>
        <div class="signup-password-control">
            <input
                id="password"
                type="password"
                name="password"
                placeholder="Create a strong password"
                autocomplete="new-password"
                aria-describedby="password-requirements password-strength-warning"
                required
            >
            <button class="signup-password-toggle" type="button" aria-controls="password" aria-label="Show password">Show</button>
        </div>
        <label for="confirm_password">Confirm password</label>
        <input
            id="confirm_password"
            type="password"
            name="confirm_password"
            placeholder="Enter your password again"
            autocomplete="new-password"
            aria-describedby="password-match-hint"
            aria-invalid="false"
            required
        >
        <p class="password-match-hint" id="password-match-hint" aria-live="polite"></p>

        <div class="password-requirements" id="password-requirements" aria-live="polite">
            <p>Password must include:</p>
            <ul>
                <li data-password-rule="length">At least 8 characters</li>
                <li data-password-rule="uppercase">One uppercase letter</li>
                <li data-password-rule="lowercase">One lowercase letter</li>
                <li data-password-rule="number">One number</li>
                <li data-password-rule="symbol">One symbol</li>
            </ul>
        </div>
        <p class="password-strength-warning" id="password-strength-warning" aria-live="polite" hidden>Password does not meet all requirements yet.</p>

        <button type="submit" class="signup-submit">
            Create applicant account
        </button>

    </form>

    <p>
        Already have an account? <a href="login.php">Sign in</a>
    </p>

    </div></section>
</main>

<dialog class="privacy-dialog" id="privacy-dialog" aria-labelledby="privacy-dialog-title">
    <p class="eyebrow">PRIVACY NOTICE</p>
    <h2 id="privacy-dialog-title">Your privacy matters.</h2>
    <p>Your personal information is handled in accordance with the Data Privacy Act of 2012 (RA 10173) and used to manage your business permit application.</p>
    <form method="dialog">
        <button type="submit">Continue to sign up</button>
    </form>
</dialog>

<script>
const passwordInput = document.getElementById("password");
const confirmPasswordInput = document.getElementById("confirm_password");
const passwordToggle = document.querySelector(".signup-password-toggle");
const passwordMatchHint = document.getElementById("password-match-hint");
const passwordStrengthWarning = document.getElementById("password-strength-warning");
const passwordRules = {
    length: (value) => value.length >= 8,
    uppercase: (value) => /[A-Z]/.test(value),
    lowercase: (value) => /[a-z]/.test(value),
    number: (value) => /[0-9]/.test(value),
    symbol: (value) => /[^A-Za-z0-9]/.test(value)
};

function updatePasswordFeedback() {
    const isStrongPassword = Object.values(passwordRules).every((passes) => passes(passwordInput.value));
    passwordStrengthWarning.hidden = passwordInput.value === "" || isStrongPassword;

    for (const [rule, passes] of Object.entries(passwordRules)) {
        const item = document.querySelector(`[data-password-rule="${rule}"]`);
        item.classList.toggle("is-met", passes(passwordInput.value));
    }

    passwordInput.setCustomValidity(passwordInput.value && !isStrongPassword ? "Your password does not meet all the requirements." : "");
    const passwordsMatch = confirmPasswordInput.value !== "" && passwordInput.value === confirmPasswordInput.value;
    const hasConfirmation = confirmPasswordInput.value !== "";
    confirmPasswordInput.setCustomValidity(confirmPasswordInput.value && !passwordsMatch ? "Passwords do not match." : "");
    confirmPasswordInput.classList.toggle("is-match", passwordsMatch);
    confirmPasswordInput.classList.toggle("is-mismatch", hasConfirmation && !passwordsMatch);
    confirmPasswordInput.setAttribute("aria-invalid", hasConfirmation && !passwordsMatch ? "true" : "false");
    passwordMatchHint.textContent = confirmPasswordInput.value ? (passwordsMatch ? "Passwords match." : "Passwords do not match yet.") : "";
    passwordMatchHint.classList.toggle("is-match", passwordsMatch);
}

passwordInput.addEventListener("input", updatePasswordFeedback);
confirmPasswordInput.addEventListener("input", updatePasswordFeedback);
passwordToggle.addEventListener("click", () => {
    const showPassword = passwordInput.type === "password";
    passwordInput.type = showPassword ? "text" : "password";
    confirmPasswordInput.type = showPassword ? "text" : "password";
    passwordToggle.textContent = showPassword ? "Hide" : "Show";
    passwordToggle.setAttribute("aria-label", showPassword ? "Hide password" : "Show password");
});
</script>

<?php if ($show_privacy_notice): ?>
    <script>
        document.getElementById("privacy-dialog").showModal();
    </script>
<?php endif; ?>

</body>
</html>
