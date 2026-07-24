# Changelog

## Phase 1 — RBAC Foundation (Auth + Schema)

### `schema.sql` (new)
- Created `dashboard_rbac` database (`utf8mb4`).
- Added `roles` table, seeded with `admin`, `team_lead`, `agent`.
- Added `teams` table, seeded with `Team Alpha`, `Team Beta`.
- Added `users` table (`username`, `password_hash`, `full_name`, `role_id` FK, `team_id` FK nullable for admins), seeded with 1 admin, 2 team leads, 4 agents (all test accounts use password `Password123!`, bcrypt-hashed).
- Added `data_records` table (`metric_name`, `value`, `agent_id` FK, `team_id` FK), seeded with 8 sample records across the 4 agents.
- Verified: imports cleanly via `mysql -u root < schema.sql`; row counts and joins spot-checked.

### `api/config/db_config.php` (new)
- PDO connection to `dashboard_rbac` using XAMPP defaults (`localhost` / `root` / empty password).
- `PDO::ERRMODE_EXCEPTION`, `FETCH_ASSOC` default, real prepared statements (`EMULATE_PREPARES` off).
- On `PDOException`: logs the real error server-side, returns a generic JSON 500 to the client (no credential/driver leakage).

### `index.php` (new)
- Bootstrap 5 login page (username + password form).
- If a session already exists, redirects straight to `dashboard.php`.
- Submits via `fetch()` to `api/auth/login.php`; shows an inline alert on failure, redirects to `dashboard.php` on success.

### `api/auth/login.php` (new)
- Accepts `POST username`, `password`.
- Looks up user + joined role name via prepared statement.
- Verifies password with `password_verify()`; generic "Invalid username or password" message on any failure (doesn't reveal whether the username exists).
- `session_regenerate_id(true)` on successful login to prevent session fixation.
- Sets `$_SESSION['user_id']`, `['username']`, `['role']`, `['team_id']`.
- Returns JSON `{ success, message }`.
- Verified end-to-end against live Apache/MySQL: correct password → `200 {"success":true}` + session cookie; wrong password → `401 {"success":false}`.

### `includes/header.php` (new)
- Session guard: starts the session, redirects to `index.php` if `$_SESSION['user_id']` isn't set.
- Shared `<head>` (Bootstrap 5 CSS + `assets/css/style.css`) for protected pages to include.

### `api/auth/logout.php` (new)
- Clears `$_SESSION`, expires the session cookie, calls `session_destroy()`, redirects to `index.php`.

### Bug caught during verification
- Initial `schema.sql` seed used a placeholder bcrypt hash for `Password123!` that didn't actually verify. Regenerated the hash with `password_hash('Password123!', PASSWORD_DEFAULT)` on the local PHP CLI, confirmed with `password_verify()`, and swapped it into all 7 seeded users before it could cause a false "it's broken" moment during testing.

---

## Phase 2 — Dynamic Dashboard + Role-Filtered Records API

### `schema.sql` (modified)
- Added `status` column to `data_records` (`ENUM('pending','in_progress','completed')`, default `pending`) so the dashboard table has something to badge/filter on.
- Re-seeded the 8 sample records with a mix of statuses.
- Verified: re-imports cleanly; `SELECT` spot-check confirms all 8 rows have the expected status values.

### `api/auth/login.php` (modified)
- Query now also selects `u.full_name`; session now stores `$_SESSION['full_name']` in addition to the existing fields.
- Needed because the dashboard nav bar displays the logged-in user's full name, which Phase 1's session payload didn't carry.

### `api/records/get_records.php` (new)
- Requires `$_SESSION['user_id']`; returns `401 {status:"error"}` JSON if missing.
- Single base query (joins `users` + `teams` for agent/team names) with the `WHERE`/bound-params swapped per role:
  - `admin` / `ops_manager` → no `WHERE`, all rows.
  - `team_lead` → `WHERE dr.team_id = :team_id` (from session).
  - `agent` → `WHERE dr.agent_id = :agent_id` (from session).
  - Unrecognized role → `403`.
- All params bound via prepared statements.
- Returns `{ status: "success", data: [...] }`.
- Verified with curl against live sessions: admin → 8 rows, `tlead1` → 4 (Team Alpha only), `agent1` → 2 (own records only), no session → `401`.

### `includes/footer.php` (new)
- Closes the `<body>/<html>` opened by `header.php`, loads the Bootstrap JS bundle.
- Supports a `$pageScripts` array (set before including) so pages can request extra `<script>` tags without hardcoding them into the shared footer.

### `dashboard.php` (new)
- Guarded by `includes/header.php` (redirects to `index.php` if not logged in).
- Nav bar: full name + role badge + Logout link (hits `api/auth/logout.php`).
- Control bar, server-rendered per role:
  - Search input — always visible.
  - Team filter dropdown + Export CSV button — `admin`/`ops_manager` only (team list queried directly from `teams` table since the page already talks to the DB for this).
  - Add New Record button — `admin`/`ops_manager`/`team_lead`.
- Table: Record ID, Agent Name, Team Name, Metric/Task, Status, Created At, Actions — populated client-side.
- Emits `window.CURRENT_USER = {id, role, team_id}` from the session so `dashboard.js` can make role-based rendering decisions without another round trip.
- Note: these server-side checks are UX only — `get_records.php` enforces the actual access control independently.

### `assets/js/dashboard.js` (new)
- Fetches `api/records/get_records.php` once on `DOMContentLoaded`, caches the result, and redirects to `index.php` on a `401`.
- Search box and team-filter dropdown both filter the cached array client-side (no extra requests) and re-render `#tableBody`.
- Edit/Delete buttons render per row only when `CURRENT_USER.role` is `admin`/`ops_manager`/`team_lead`; hidden entirely for `agent`.
- Status values rendered as color-coded badges (completed/in_progress/pending).
- All interpolated values passed through an `escapeHtml()` helper before hitting `innerHTML` (XSS guard, since row data is user/team-controlled content).
- Edit/Delete/Add New Record click handlers currently just `console.log` — wiring to `add_record.php`/`update_record.php` is explicitly Phase 3, not built yet.
- Export CSV (admin/ops_manager only) builds a CSV client-side from the currently loaded records and triggers a download — no server round trip.

### Verified end-to-end (Playwright, headless Chromium, real Apache/MySQL)
- **admin1**: 8 rows, team filter + Export CSV + Add button present, Edit/Delete on every row, zero console errors.
- **tlead1**: 4 rows (Team Alpha only), no team filter/export (correctly hidden), Add + Edit/Delete present.
- **agent1**: 2 rows (own records only), no team filter/export/add/Edit/Delete — read-only view as specified.
- Search box tested against a non-matching term on all three roles → correctly renders "No records found."

---

## Phase 3 — CRUD (Add / Edit / Delete Records)

### `api/records/add_record.php` (built out — was an empty stub)
- Allowed roles: `admin`, `ops_manager`, `team_lead` (`agent` → `403`).
- Accepts `agent_id`, `metric_name`, `value`, `status` (validated: required, numeric value, status in the 3-value enum).
- Looks up the chosen agent's real `team_id` server-side and uses that for the insert — the client never supplies `team_id` directly, so a record can't be created with a mismatched agent/team pair.
- `team_lead` additionally restricted: the chosen agent must belong to their own team, or `403`.

### `api/records/update_record.php` (built out — was an empty stub)
- Same role gate as add. Accepts `record_id`, `metric_name`, `value`, `status` — **not** `agent_id`/`team_id` (reassigning the owning agent is out of scope; keeps validation simple).
- Looks up the existing record's `team_id` to enforce the `team_lead`-can-only-touch-their-own-team rule; `404` if the record doesn't exist.

### `api/records/delete_record.php` (new — no stub existed)
- Same role gate + same team-ownership check as update, applied before `DELETE`.

### `dashboard.php` (modified)
- Added a shared Add/Edit modal (Bootstrap), rendered only when `$canManageRecords` is true.
- Agent dropdown in the modal is populated server-side from a role-scoped query (`admin`/`ops_manager`: all agents; `team_lead`: agents on their own team only) and passed to JS as `window.AGENTS`.

### `assets/js/dashboard.js` (modified)
- Add/Edit modal wiring: "Add New Record" opens it empty; each row's "Edit" button opens it pre-filled from the cached record and locks the agent field (agent reassignment isn't supported by the API, so the control is disabled rather than removed — the value is still visible for context).
- Form submit routes to `add_record.php` or `update_record.php` based on whether a `record_id` is present, shows inline errors on failure, and reloads the table from the server on success (rather than patching the DOM manually, to stay in sync with what the DB actually has).
- Delete button uses a native `confirm()` guard, posts to `delete_record.php`, then reloads the table.

### Verified (curl, all three roles + boundary cases)
- `agent1` → add/update/delete all correctly `403`.
- `tlead2` (Team Beta) → blocked (`403`) from adding/editing/deleting a Team Alpha record.
- `tlead1` (Team Alpha) → successfully added, edited, then deleted a record scoped to their own team; record count returned to baseline afterward.

### Verified (Playwright, full UI flow, admin1)
- Add: filled the modal (agent, metric, value, status), submitted, row count went 8→9, new row visible with correct data.
- Edit: opened the new row's Edit button, changed metric name + status, row updated in place.
- Delete: clicked Delete, accepted the native confirm dialog, row count back to 8, zero console errors throughout.

---

## Phase 2 follow-up — KPI Summary Cards

### `api/records/get_records.php` (modified)
- Response now includes a `summary` block alongside `data`: `{ total, pending, in_progress, completed }`.
- Computed by tallying the `status` values of the already role-scoped `$records` array in PHP — no second query — so the counts are guaranteed to match exactly what that role is allowed to see (same scoping as the table itself).

### `dashboard.php` (modified)
- Added a 4-card KPI row (Total Records, Pending, In Progress, Completed) above the control bar, same for every role — the numbers are what differ per role, not the cards themselves.

### `assets/js/dashboard.js` (modified)
- `renderKpis()` populates the 4 card values from `result.summary` on every `loadRecords()` call (initial load, and after any add/edit/delete).
- Deliberately **not** recalculated from the client-side search/team filter — the cards answer "how much exists in my role's scope," independent of what's currently typed into the search box. Filtering the table doesn't move the KPI numbers.

### Verified
- curl: `admin1` → `{total:5, pending:2, in_progress:1, completed:2}` (matches live DB state); `agent1` → `{total:1, pending:0, in_progress:0, completed:1}` (own record only).
- Playwright (admin1): KPI card DOM values (`5/2/1/2`) matched the API response exactly, zero console errors, screenshot confirms clean rendering above the control bar.

---

## Not yet built (next up)
- `includes/sidebar.php` (currently unused — dashboard.php doesn't include it yet).
- `assets/css/style.css`, `assets/js/{app,auth}.js` (still empty stubs).
- Optional: DataTables/pagination upgrade for the records table.
- Reassigning a record's agent/team on edit (deliberately out of scope for Phase 3 — would need re-validating the agent/team relationship).
