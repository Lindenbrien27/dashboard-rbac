<?php
/**
 * Authenticates a user and starts a session.
 * Expects POST: username, password.
 * Responds with JSON: { success, message }
 */

session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/db_config.php';

// Only allow POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '' || $password === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Username and password are required.']);
    exit;
}

// Look up the user along with their role name (prepared statement - no injection risk).
$stmt = $pdo->prepare('
    SELECT u.id, u.username, u.password_hash, u.full_name, u.team_id, r.role_name
    FROM users u
    JOIN roles r ON r.id = u.role_id
    WHERE u.username = :username
    LIMIT 1
');
$stmt->execute(['username' => $username]);
$user = $stmt->fetch();

// Use a generic message for both "no such user" and "wrong password"
// so we don't leak which usernames exist.
if (!$user || !password_verify($password, $user['password_hash'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Invalid username or password.']);
    exit;
}

// Prevent session fixation by issuing a fresh session ID on login.
session_regenerate_id(true);

$_SESSION['user_id']  = $user['id'];
$_SESSION['username'] = $user['username'];
$_SESSION['full_name'] = $user['full_name'];
$_SESSION['role']     = $user['role_name'];
$_SESSION['team_id']  = $user['team_id']; // null for admins/ops_managers

echo json_encode(['success' => true, 'message' => 'Login successful.']);
