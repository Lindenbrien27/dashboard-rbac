/**
 * Dashboard table: fetches role-filtered records once, then does all
 * search/team filtering client-side against the cached copy.
 */

(function () {
    const tableBody = document.getElementById('tableBody');
    const searchInput = document.getElementById('searchInput');
    const teamFilter = document.getElementById('teamFilter'); // null for non-admin roles
    const exportCsvBtn = document.getElementById('exportCsvBtn'); // null for non-admin roles
    const addRecordBtn = document.getElementById('addRecordBtn'); // null for agents

    const MANAGE_ROLES = ['admin', 'ops_manager', 'team_lead'];
    const canManageRecords = MANAGE_ROLES.includes(window.CURRENT_USER.role);

    let allRecords = [];

    document.addEventListener('DOMContentLoaded', loadRecords);

    async function loadRecords() {
        try {
            const response = await fetch('api/records/get_records.php');

            if (response.status === 401) {
                // Session expired/missing - bounce back to login.
                window.location.href = 'index.php';
                return;
            }

            const result = await response.json();

            if (result.status !== 'success') {
                renderMessage(result.message || 'Unable to load records.');
                return;
            }

            allRecords = result.data;
            renderKpis(result.summary);
            applyFilters();
        } catch (err) {
            renderMessage('Network error while loading records.');
        }
    }

    // --- Filtering -----------------------------------------------------

    function applyFilters() {
        const searchTerm = searchInput.value.trim().toLowerCase();
        const teamValue = teamFilter ? teamFilter.value : '';

        const filtered = allRecords.filter((record) => {
            const matchesTeam = !teamValue || record.team_name === teamValue;

            const matchesSearch = !searchTerm || [
                record.agent_name,
                record.team_name,
                record.metric_name,
                record.status,
            ].some((field) => String(field).toLowerCase().includes(searchTerm));

            return matchesTeam && matchesSearch;
        });

        renderRows(filtered);
    }

    searchInput.addEventListener('input', applyFilters);
    if (teamFilter) {
        teamFilter.addEventListener('change', applyFilters);
    }

    // --- KPI cards ---------------------------------------------------------
    // Reflects the full role-scoped result set from the server, not the
    // client-side search/team filter - these are meant to answer "how much
    // is there in total for my scope", independent of what's currently typed
    // into the search box.

    function renderKpis(summary) {
        if (!summary) return;
        document.getElementById('kpiTotal').textContent = summary.total;
        document.getElementById('kpiPending').textContent = summary.pending;
        document.getElementById('kpiInProgress').textContent = summary.in_progress;
        document.getElementById('kpiCompleted').textContent = summary.completed;
    }

    // --- Rendering -------------------------------------------------------

    function renderRows(records) {
        if (records.length === 0) {
            renderMessage('No records found.');
            return;
        }

        tableBody.innerHTML = records.map(rowHtml).join('');
    }

    function renderMessage(message) {
        tableBody.innerHTML = `
            <tr><td colspan="7" class="text-center text-muted py-4">${escapeHtml(message)}</td></tr>
        `;
    }

    function rowHtml(record) {
        return `
            <tr>
                <td>${record.record_id}</td>
                <td>${escapeHtml(record.agent_name)}</td>
                <td>${escapeHtml(record.team_name)}</td>
                <td>${escapeHtml(record.metric_name)}</td>
                <td>${statusBadge(record.status)}</td>
                <td>${formatDate(record.created_at)}</td>
                <td>${canManageRecords ? actionButtons(record.record_id) : ''}</td>
            </tr>
        `;
    }

    function actionButtons(recordId) {
        return `
            <button type="button" class="btn btn-sm btn-outline-primary btn-edit" data-id="${recordId}">Edit</button>
            <button type="button" class="btn btn-sm btn-outline-danger btn-delete" data-id="${recordId}">Delete</button>
        `;
    }

    function statusBadge(status) {
        const classes = {
            completed: 'bg-success',
            in_progress: 'bg-warning text-dark',
            pending: 'bg-secondary',
        };
        const badgeClass = classes[status] || 'bg-secondary';
        const label = String(status).replace('_', ' ');
        return `<span class="badge ${badgeClass} text-capitalize">${escapeHtml(label)}</span>`;
    }

    function formatDate(isoString) {
        const date = new Date(isoString.replace(' ', 'T'));
        return Number.isNaN(date.getTime()) ? isoString : date.toLocaleString();
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value ?? '';
        return div.innerHTML;
    }

    // --- Actions (Edit/Delete/Add) ----------------------------------------

    const recordModalEl = document.getElementById('recordModal');
    const recordModal = recordModalEl ? new bootstrap.Modal(recordModalEl) : null;
    const recordForm = document.getElementById('recordForm');
    const recordFormError = document.getElementById('recordFormError');
    const recordModalLabel = document.getElementById('recordModalLabel');
    const recordIdInput = document.getElementById('recordId');
    const agentSelect = document.getElementById('agentSelect');
    const metricNameInput = document.getElementById('metricName');
    const recordValueInput = document.getElementById('recordValue');
    const statusSelect = document.getElementById('statusSelect');
    const agentSelectDefaultHtml = agentSelect ? agentSelect.innerHTML : '';

    function openAddModal() {
        recordForm.reset();
        recordIdInput.value = '';
        agentSelect.innerHTML = agentSelectDefaultHtml;
        agentSelect.disabled = false;
        recordModalLabel.textContent = 'Add New Record';
        recordFormError.classList.add('d-none');
        recordModal.show();
    }

    function openEditModal(recordId) {
        const record = allRecords.find((r) => String(r.record_id) === String(recordId));
        if (!record) return;

        recordForm.reset();
        recordIdInput.value = record.record_id;
        metricNameInput.value = record.metric_name;
        recordValueInput.value = record.value;
        statusSelect.value = record.status;

        // The agent on a record can't be reassigned here - show it, but
        // locked, since it's outside what update_record.php accepts.
        agentSelect.innerHTML = `<option value="${record.agent_id}">${escapeHtml(record.agent_name)}</option>`;
        agentSelect.disabled = true;

        recordModalLabel.textContent = 'Edit Record';
        recordFormError.classList.add('d-none');
        recordModal.show();
    }

    tableBody.addEventListener('click', (event) => {
        const editBtn = event.target.closest('.btn-edit');
        const deleteBtn = event.target.closest('.btn-delete');

        if (editBtn) {
            openEditModal(editBtn.dataset.id);
        } else if (deleteBtn) {
            handleDelete(deleteBtn.dataset.id);
        }
    });

    if (addRecordBtn) {
        addRecordBtn.addEventListener('click', openAddModal);
    }

    if (recordForm) {
        recordForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            recordFormError.classList.add('d-none');

            const isEdit = recordIdInput.value !== '';
            const endpoint = isEdit ? 'api/records/update_record.php' : 'api/records/add_record.php';
            const formData = new FormData(recordForm);

            try {
                const response = await fetch(endpoint, { method: 'POST', body: formData });
                const result = await response.json();

                if (result.status !== 'success') {
                    recordFormError.textContent = result.message || 'Unable to save record.';
                    recordFormError.classList.remove('d-none');
                    return;
                }

                recordModal.hide();
                await loadRecords();
            } catch (err) {
                recordFormError.textContent = 'Network error while saving record.';
                recordFormError.classList.remove('d-none');
            }
        });
    }

    async function handleDelete(recordId) {
        if (!window.confirm('Delete this record? This cannot be undone.')) {
            return;
        }

        try {
            const formData = new FormData();
            formData.append('record_id', recordId);

            const response = await fetch('api/records/delete_record.php', { method: 'POST', body: formData });
            const result = await response.json();

            if (result.status !== 'success') {
                window.alert(result.message || 'Unable to delete record.');
                return;
            }

            await loadRecords();
        } catch (err) {
            window.alert('Network error while deleting record.');
        }
    }

    // --- CSV export (admin/ops_manager only) ------------------------------

    if (exportCsvBtn) {
        exportCsvBtn.addEventListener('click', () => {
            const headers = ['Record ID', 'Agent Name', 'Team Name', 'Metric/Task', 'Status', 'Created At'];
            const rows = allRecords.map((r) => [
                r.record_id, r.agent_name, r.team_name, r.metric_name, r.status, r.created_at,
            ]);

            const csv = [headers, ...rows]
                .map((row) => row.map(csvEscape).join(','))
                .join('\n');

            const blob = new Blob([csv], { type: 'text/csv' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = 'records_export.csv';
            link.click();
            URL.revokeObjectURL(url);
        });
    }

    function csvEscape(value) {
        const str = String(value ?? '');
        return /[",\n]/.test(str) ? `"${str.replace(/"/g, '""')}"` : str;
    }
})();
