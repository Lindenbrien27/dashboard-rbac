<?php
/**
 * Updates an existing data_records row's metric_name/value/status.
 * Allowed roles: admin, ops_manager, team_lead (agents are read-only).
 * The agent/team a record belongs to is never editable here - that
 * avoids having to re-validate an agent/team pair on every edit.
 *
 * Expects POST: record_id, metric_name, value, status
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
    echo json_encode(['status' => 'error', 'message' => 'You are not permitted to edit records.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../config/db_config.php';

$recordId = filter_input(INPUT_POST, 'record_id', FILTER_VALIDATE_INT);
$metricName = trim($_POST['metric_name'] ?? '');
$value = filter_input(INPUT_POST, 'value', FILTER_VALIDATE_FLOAT);
$status = $_POST['status'] ?? '';

$allowedStatuses = ['pending', 'in_progress', 'completed'];

if (!$recordId || $metricName === '' || $value === false || $value === null || !in_array($status, $allowedStatuses, true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing or invalid fields.']);
    exit;
}

// Fetch the record's team so team_leads can be scoped to their own team.
$lookup = $pdo->prepare('SELECT team_id FROM data_records WHERE record_id = :record_id LIMIT 1');
$lookup->execute(['record_id' => $recordId]);
$record = $lookup->fetch();

if (!$record) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Record not found.']);
    exit;
}

if ($role === 'team_lead' && (int) $record['team_id'] !== (int) $_SESSION['team_id']) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'You can only edit records for your own team.']);
    exit;
}

$updateStmt = $pdo->prepare('
    UPDATE data_records
    SET metric_name = :metric_name, value = :value, status = :status
    WHERE record_id = :record_id
');
$updateStmt->execute([
    'metric_name' => $metricName,
    'value' => $value,
    'status' => $status,
    'record_id' => $recordId,
]);

echo json_encode(['status' => 'success', 'message' => 'Record updated.']);
