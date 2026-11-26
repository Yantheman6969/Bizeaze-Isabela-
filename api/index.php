<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function respond(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $action = $_GET['action'] ?? 'health';
    $pdo = db();

    if ($action === 'health') {
        respond(['ok' => true, 'service' => 'BIZEASE_ISABELA API', 'municipality' => MUNICIPALITY_NAME, 'database' => DB_NAME]);
    }

    if ($action === 'applications') {
        $role = $_GET['role'] ?? 'applicant';
        $sql = 'SELECT a.permit_code, b.business_name, a.application_type, a.submitted_at, a.status, a.assessed_fee
                FROM applications a INNER JOIN businesses b ON b.id = a.business_id';
        $params = [];
        if ($role === 'applicant') {
            $sql .= " WHERE a.applicant_id = (SELECT id FROM users WHERE email = 'juan.delacruz@example.test' LIMIT 1)";
        }
        $sql .= ' ORDER BY a.submitted_at DESC, a.id DESC LIMIT 25';
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        respond(['ok' => true, 'data' => $statement->fetchAll()]);
    }

    if ($action === 'dashboard') {
        $role = $_GET['role'] ?? 'applicant';
        $scope = $role === 'applicant' ? " WHERE applicant_id = (SELECT id FROM users WHERE email = 'juan.delacruz@example.test' LIMIT 1)" : '';
        $counts = $pdo->query("SELECT COUNT(*) AS total, SUM(status = 'Approved') AS approved, COALESCE(SUM(assessed_fee), 0) AS fees FROM applications{$scope}")->fetch();
        $points = $pdo->query("SELECT point_type, label, latitude, longitude, status FROM infrastructure_points ORDER BY id DESC")->fetchAll();
        respond(['ok' => true, 'role' => $role, 'stats' => ['total' => (int) $counts['total'], 'approved' => (int) $counts['approved'], 'fees' => (float) $counts['fees']], 'infrastructure' => $points]);
    }

    if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $name = trim((string) ($input['full_name'] ?? ''));
        $username = trim((string) ($input['username'] ?? ''));
        $email = filter_var(trim((string) ($input['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $password = (string) ($input['password'] ?? '');
        if (strlen($name) < 2 || strlen($name) > 120 || !preg_match('/^[a-zA-Z0-9_.-]{3,60}$/', $username) || !$email || strlen($password) < 8) {
            respond(['ok' => false, 'message' => 'Enter a valid name, username, email, and password of at least 8 characters.'], 422);
        }
        try {
            $statement = $pdo->prepare('INSERT INTO users (full_name, username, email, password_hash, role, municipality) VALUES (:full_name, :username, :email, :password_hash, \'applicant\', :municipality)');
            $statement->execute(['full_name' => $name, 'username' => $username, 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'municipality' => MUNICIPALITY_NAME]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                respond(['ok' => false, 'message' => 'That username or email is already registered.'], 409);
            }
            throw $exception;
        }
        respond(['ok' => true, 'message' => 'Account created. You can now sign in.']);
    }

    if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $statement = $pdo->prepare('SELECT id, full_name, username, email, role, municipality, password_hash FROM users WHERE username = :username AND is_active = 1 LIMIT 1');
        $statement->execute(['username' => trim((string) ($input['username'] ?? ''))]);
        $user = $statement->fetch();
        if (!$user || !password_verify($input['password'] ?? '', $user['password_hash'])) {
            respond(['ok' => false, 'message' => 'Invalid email or password.'], 401);
        }
        unset($user['password_hash']);
        respond(['ok' => true, 'user' => $user]);
    }

    respond(['ok' => false, 'message' => 'Unknown action.'], 404);
} catch (Throwable $error) {
    respond(['ok' => false, 'message' => 'Database service unavailable.', 'detail' => $error->getMessage()], 500);
}