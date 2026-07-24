<?php
/**
 * Deletes a data_records row.
 * Allowed roles: admin, ops_manager, team_lead (agents are read-only).
 *
 * Expects POST: record_id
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
    echo json_encode(['status' => 'error', 'message' => 'You are not permitted to delete records.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../config/db_config.php';

$recordId = filter_input(INPUT_POST, 'record_id', FILTER_VALIDATE_INT);

if (!$recordId) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing or invalid record_id.']);
    exit;
}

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
    echo json_encode(['status' => 'error', 'message' => 'You can only delete records for your own team.']);
    exit;
}

$deleteStmt = $pdo->prepare('DELETE FROM data_records WHERE record_id = :record_id');
$deleteStmt->execute(['record_id' => $recordId]);

echo json_encode(['status' => 'success', 'message' => 'Record deleted.']);
