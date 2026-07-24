<?php
/**
 * Creates a new data_records row.
 * Allowed roles: admin, ops_manager, team_lead (agents are read-only).
 *
 * Expects POST: agent_id, metric_name, value, status
 * The record's team_id is derived from the chosen agent's own team_id -
 * it is never trusted from client input, so a record can't be created
 * with an agent/team mismatch.
 *
 * Response: { status: "success", message }
 */

session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated.']);
    exit;
}

$role = $_SESSION['role'];
if (!in_array($role, ['admin', 'ops_manager', 'team_lead'], true)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'You are not permitted to add records.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../config/db_config.php';

$agentId = filter_input(INPUT_POST, 'agent_id', FILTER_VALIDATE_INT);
$metricName = trim($_POST['metric_name'] ?? '');
$value = filter_input(INPUT_POST, 'value', FILTER_VALIDATE_FLOAT);
$status = $_POST['status'] ?? '';

$allowedStatuses = ['pending', 'in_progress', 'completed'];

if (!$agentId || $metricName === '' || $value === false || $value === null || !in_array($status, $allowedStatuses, true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing or invalid fields.']);
    exit;
}

// Look up the agent's real team - never trust a client-supplied team_id.
$agentStmt = $pdo->prepare('
    SELECT u.id, u.team_id, r.role_name
    FROM users u
    JOIN roles r ON r.id = u.role_id
    WHERE u.id = :agent_id
    LIMIT 1
');
$agentStmt->execute(['agent_id' => $agentId]);
$agent = $agentStmt->fetch();

if (!$agent || $agent['role_name'] !== 'agent') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Selected agent does not exist.']);
    exit;
}

// Team leads may only create records for agents on their own team.
if ($role === 'team_lead' && (int) $agent['team_id'] !== (int) $_SESSION['team_id']) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'You can only add records for your own team.']);
    exit;
}

$insertStmt = $pdo->prepare('
    INSERT INTO data_records (metric_name, value, status, agent_id, team_id)
    VALUES (:metric_name, :value, :status, :agent_id, :team_id)
');
$insertStmt->execute([
    'metric_name' => $metricName,
    'value' => $value,
    'status' => $status,
    'agent_id' => $agentId,
    'team_id' => $agent['team_id'],
]);

echo json_encode(['status' => 'success', 'message' => 'Record created.']);
