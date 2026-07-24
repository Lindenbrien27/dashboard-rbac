<?php
// Session guard + shared <head>. Redirects to index.php if not logged in.
require_once __DIR__ . '/includes/header.php';

// Role helpers used to decide which controls to render server-side.
// (The API endpoint enforces these same rules independently - this is
// just so we don't render controls a role isn't allowed to use.)
$role = $_SESSION['role'];
$isAdminTier = in_array($role, ['admin', 'ops_manager'], true);
$canManageRecords = $isAdminTier || $role === 'team_lead';

// Admins/ops_managers get a team filter dropdown; fetch the team list
// directly since this page already renders server-side.
$teams = [];
$agents = [];
if ($isAdminTier || $canManageRecords) {
    require_once __DIR__ . '/api/config/db_config.php';
}
if ($isAdminTier) {
    $teams = $pdo->query('SELECT id, team_name FROM teams ORDER BY team_name')->fetchAll();
}
if ($canManageRecords) {
    // Agent list for the "Add New Record" form - scoped to the
    // team_lead's own team, unrestricted for admin/ops_manager.
    if ($isAdminTier) {
        $agents = $pdo->query("
            SELECT u.id, u.full_name, u.team_id
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE r.role_name = 'agent'
            ORDER BY u.full_name
        ")->fetchAll();
    } else {
        $agentStmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.team_id
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE r.role_name = 'agent' AND u.team_id = :team_id
            ORDER BY u.full_name
        ");
        $agentStmt->execute(['team_id' => $_SESSION['team_id']]);
        $agents = $agentStmt->fetchAll();
    }
}
?>

<nav class="navbar navbar-expand navbar-dark bg-dark px-3 mb-4">
    <span class="navbar-brand mb-0 h1">RBAC Dashboard</span>
    <div class="d-flex align-items-center ms-auto text-white gap-3">
        <span>
            <?= htmlspecialchars($_SESSION['full_name']) ?>
            <span class="badge bg-primary text-uppercase ms-1"><?= htmlspecialchars($role) ?></span>
        </span>
        <a href="api/auth/logout.php" class="btn btn-outline-light btn-sm">Logout</a>
    </div>
</nav>

<div class="container-fluid px-4">

    <!-- KPI summary cards - populated by dashboard.js from get_records.php's
         "summary" block, which is already scoped to this role's visible records. -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card shadow-sm text-center h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase">Total Records</div>
                    <div class="fs-3 fw-bold" id="kpiTotal">–</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm text-center h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase">Pending</div>
                    <div class="fs-3 fw-bold text-secondary" id="kpiPending">–</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm text-center h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase">In Progress</div>
                    <div class="fs-3 fw-bold text-warning" id="kpiInProgress">–</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm text-center h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase">Completed</div>
                    <div class="fs-3 fw-bold text-success" id="kpiCompleted">–</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Control bar -->
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <input type="text" id="searchInput" class="form-control" style="max-width: 260px;"
               placeholder="Search records...">

        <?php if ($isAdminTier): ?>
            <select id="teamFilter" class="form-select" style="max-width: 220px;">
                <option value="">All Teams</option>
                <?php foreach ($teams as $team): ?>
                    <option value="<?= htmlspecialchars($team['team_name']) ?>">
                        <?= htmlspecialchars($team['team_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button id="exportCsvBtn" type="button" class="btn btn-outline-secondary">
                Export CSV
            </button>
        <?php endif; ?>

        <?php if ($canManageRecords): ?>
            <button id="addRecordBtn" type="button" class="btn btn-primary ms-auto">
                + Add New Record
            </button>
        <?php endif; ?>
    </div>

    <!-- Records table -->
    <div class="table-responsive">
        <table class="table table-hover align-middle bg-white shadow-sm" id="recordsTable">
            <thead class="table-light">
                <tr>
                    <th>Record ID</th>
                    <th>Agent Name</th>
                    <th>Team Name</th>
                    <th>Metric/Task</th>
                    <th>Status</th>
                    <th>Created At</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="tableBody">
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">Loading records...</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManageRecords): ?>
<!-- Add / Edit Record modal - shared by both the "Add New Record" button
     and each row's "Edit" button. dashboard.js toggles its mode/title. -->
<div class="modal fade" id="recordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="recordForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="recordModalLabel">Add New Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="recordId" name="record_id">

                    <div class="mb-3">
                        <label for="agentSelect" class="form-label">Agent</label>
                        <select id="agentSelect" name="agent_id" class="form-select" required>
                            <option value="" disabled selected>Choose an agent...</option>
                            <?php foreach ($agents as $agent): ?>
                                <option value="<?= (int) $agent['id'] ?>"><?= htmlspecialchars($agent['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="metricName" class="form-label">Metric/Task</label>
                        <input type="text" id="metricName" name="metric_name" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label for="recordValue" class="form-label">Value</label>
                        <input type="number" step="0.01" id="recordValue" name="value" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label for="statusSelect" class="form-label">Status</label>
                        <select id="statusSelect" name="status" class="form-select" required>
                            <option value="pending">Pending</option>
                            <option value="in_progress">In Progress</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>

                    <div id="recordFormError" class="alert alert-danger d-none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
    // Current user context for dashboard.js - avoids a round trip just
    // to find out whose data we're looking at / what they're allowed to do.
    window.CURRENT_USER = <?= json_encode([
        'id'      => (int) $_SESSION['user_id'],
        'role'    => $role,
        'team_id' => $_SESSION['team_id'],
    ]) ?>;

    // Agent options for the Add Record form - not needed for editing
    // (the agent on a record can't be changed), only for creating new ones.
    window.AGENTS = <?= json_encode($agents) ?>;
</script>

<?php
$pageScripts = ['assets/js/dashboard.js'];
require_once __DIR__ . '/includes/footer.php';
