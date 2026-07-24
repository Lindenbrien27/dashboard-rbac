<?php
/**
 * Returns data_records rows scoped to the logged-in user's role:
 *   - admin / ops_manager : every record, all teams
 *   - team_lead           : records belonging to their own team
 *   - agent                : only their own records
 *
 * Also returns a "summary" block (total/pending/in_progress/completed
 * counts) computed over the same role-scoped result set, for the
 * dashboard's KPI cards.
 *
 * Response: { "status": "success", "data": [...], "summary": {...} }
 */

session_start();
header('Content-Type: application/json');

// Must be logged in.
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated.']);
    exit;
}

require_once __DIR__ . '/../config/db_config.php';

$role = $_SESSION['role'];

// Base query: join in agent + team names so the front end never has
// to look them up separately. Role determines the WHERE clause and
// bound params only - the column list/joins stay identical.
$baseSql = '
    SELECT
        dr.record_id,
        dr.metric_name,
        dr.value,
        dr.status,
        dr.created_at,
        dr.agent_id,
        dr.team_id,
        u.full_name AS agent_name,
        t.team_name
    FROM data_records dr
    JOIN users u ON u.id = dr.agent_id
    JOIN teams t ON t.id = dr.team_id
';

$params = [];

if (in_array($role, ['admin', 'ops_manager'], true)) {
    // Full visibility - no WHERE clause needed.
    $sql = $baseSql . ' ORDER BY dr.created_at DESC';
} elseif ($role === 'team_lead') {
    $sql = $baseSql . ' WHERE dr.team_id = :team_id ORDER BY dr.created_at DESC';
    $params['team_id'] = $_SESSION['team_id'];
} elseif ($role === 'agent') {
    $sql = $baseSql . ' WHERE dr.agent_id = :agent_id ORDER BY dr.created_at DESC';
    $params['agent_id'] = $_SESSION['user_id'];
} else {
    // Unknown/unsupported role - deny by default.
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Role not permitted to view records.']);
    exit;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

// Tallied from the already-scoped $records rather than a second query -
// the counts always match exactly what this role is allowed to see.
$summary = [
    'total' => count($records),
    'pending' => 0,
    'in_progress' => 0,
    'completed' => 0,
];
foreach ($records as $record) {
    if (isset($summary[$record['status']])) {
        $summary[$record['status']]++;
    }
}

echo json_encode(['status' => 'success', 'data' => $records, 'summary' => $summary]);
