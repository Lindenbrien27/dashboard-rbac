# dashboard_rbac

A **Role-Based Access Control (RBAC) dashboard** built in plain PHP + MySQL, running on XAMPP.
One shared database, one shared table of records — what each person sees depends entirely on
their role.

`PHP 8.2` · `MariaDB 10.4` · `Apache 2.4` · `Bootstrap 5.3` · `Vanilla JS (Fetch API)` · No framework

---

## Table of contents

- [What this is](#what-this-is)
- [The three roles](#the-three-roles)
- [Tech stack](#tech-stack)
- [Project structure](#project-structure)
- [Getting started (XAMPP)](#getting-started-xampp)
- [Test accounts](#test-accounts)
- [How access control works](#how-access-control-works)
- [Request flow](#request-flow)
- [API endpoints](#api-endpoints)
- [Database schema](#database-schema)
- [What's not built yet](#whats-not-built-yet)

---

## What this is

A small internal-tools dashboard where **agents** log work, **team leads** oversee their own
team, and **admins** see everything — all reading from the *same* `data_records` table. No
per-role duplicate tables, no separate apps. Access is enforced by which `WHERE` clause the
server adds to the query, based on who's logged in.

## The three roles

| Role | Sees | Can add/edit/delete? |
|---|---|---|
| 🛡️ **admin** / **ops_manager** | Every record, every team | ✅ Yes, anything |
| 👥 **team_lead** | Only records from agents on their own team | ✅ Yes, within their team |
| 👤 **agent** | Only their own records | ❌ Read-only |

## Tech stack

| Layer | Tool | Notes |
|---|---|---|
| Front end | HTML5 + Bootstrap 5.3.3 (CDN) | Server-rendered PHP pages, styled with Bootstrap utility classes |
| Client logic | Vanilla JavaScript + Fetch API | No jQuery, no build step, no bundler |
| Back end | PHP 8.2 | Every page/endpoint is a plain `.php` file — no router, no framework |
| Data access | PDO | Prepared statements everywhere, `EMULATE_PREPARES` off |
| Database | MariaDB 10.4 (MySQL-compatible) | 4 tables — see [Database schema](#database-schema) |
| Server | Apache 2.4 | Serves files straight out of `htdocs/dashboard_project` |
| Auth | Native PHP sessions | `password_hash()` / `password_verify()`, session regenerated on login |

## Project structure

```
dashboard_project/
├── index.php                  # login page
├── dashboard.php               # main view — nav, KPI cards, table, Add/Edit modal
├── schema.sql                  # full DB rebuild script + seed data
├── CHANGELOG.md                # running build log
│
├── includes/
│   ├── header.php              # session guard + shared <head>
│   ├── footer.php               # closes <body>, loads Bootstrap JS + page scripts
│   └── sidebar.php              # empty stub — not wired in yet
│
├── api/
│   ├── config/
│   │   └── db_config.php        # PDO connection, XAMPP defaults
│   ├── auth/
│   │   ├── login.php            # verifies password, starts session
│   │   └── logout.php           # destroys session
│   └── records/
│       ├── get_records.php      # role-scoped SELECT + KPI summary
│       ├── add_record.php       # INSERT, team derived from agent
│       ├── update_record.php    # UPDATE metric/value/status
│       └── delete_record.php    # DELETE, team-lead scoped
│
└── assets/
    ├── css/style.css            # empty stub — Bootstrap covers styling so far
    └── js/
        ├── dashboard.js          # fetch, render, filter, modal, CSV export
        ├── auth.js               # empty stub — login page's JS is inline in index.php
        └── app.js                # empty stub — unused
```

## Getting started (XAMPP)

1. **Start services** — open the XAMPP Control Panel, start **Apache** and **MySQL**.
2. **Import the database** — open [phpMyAdmin](http://localhost/phpmyadmin), go to **Import**,
   choose `schema.sql`, and run it. This creates the `dashboard_rbac` database and seeds it with
   test data. (Re-running it any time resets everything back to the original seed.)
3. **Open the app** — visit `http://localhost/dashboard_project/index.php`.
4. **Log in** with any account below.

## Test accounts

All seeded accounts share the same password: **`Password123!`**

| Username | Full name | Role | Team |
|---|---|---|---|
| `admin1` | Alice Admin | admin | — |
| `tlead1` | Tom Leadford | team_lead | Team Alpha |
| `tlead2` | Tina Leadson | team_lead | Team Beta |
| `agent1` | Andy Agent | agent | Team Alpha |
| `agent2` | Amy Agentson | agent | Team Alpha |
| `agent3` | Aaron Agentile | agent | Team Beta |
| `agent4` | Ana Agentford | agent | Team Beta |

## How access control works

There's **one** `data_records` table. Every record has an `agent_id` (who it belongs to) and a
`team_id` (derived from that agent's team — never set directly). `api/records/get_records.php`
runs the same base query for everyone and only changes the `WHERE` clause:

```php
if (admin / ops_manager)   →  no WHERE — every row
if (team_lead)             →  WHERE team_id  = :team_id   (their own team)
if (agent)                 →  WHERE agent_id = :user_id   (their own records only)
```

Every write endpoint (`add_record.php`, `update_record.php`, `delete_record.php`) re-checks this
same rule server-side — hiding a button in the UI is a convenience, not the actual security
boundary.

## Request flow

```mermaid
flowchart LR
    A["Browser<br/>HTML + Bootstrap 5<br/>+ Fetch API"] -->|"① load page"| B["index.php / dashboard.php<br/>PHP 8.2 + Apache"]
    A -->|"② fetch() call"| C["api/auth/*.php<br/>api/records/*.php"]
    C --> D["$_SESSION<br/>user_id · role · team_id"]
    C --> E["PDO<br/>prepared statements"]
    E --> F[("MariaDB 10.4<br/>dashboard_rbac")]
    F --> E
    E --> C
    C -->|"③ JSON response"| A
```

## API endpoints

| Endpoint | Method | Who can call it | What it does |
|---|---|---|---|
| `api/auth/login.php` | POST | Anyone | Verifies credentials, starts session |
| `api/auth/logout.php` | GET | Logged-in users | Destroys session |
| `api/records/get_records.php` | GET | Logged-in users | Returns role-scoped records + KPI summary |
| `api/records/add_record.php` | POST | admin / ops_manager / team_lead | Creates a record |
| `api/records/update_record.php` | POST | admin / ops_manager / team_lead | Edits metric/value/status |
| `api/records/delete_record.php` | POST | admin / ops_manager / team_lead | Deletes a record |

All endpoints return JSON in the shape `{ "status": "success" | "error", ... }` and respond
`401` if there's no valid session.

## Database schema

```mermaid
erDiagram
    ROLES ||--o{ USERS : "role_id"
    TEAMS |o--o{ USERS : "team_id (nullable)"
    TEAMS ||--o{ DATA_RECORDS : "team_id"
    USERS ||--o{ DATA_RECORDS : "agent_id"

    ROLES {
        int id PK
        varchar role_name
    }
    TEAMS {
        int id PK
        varchar team_name
    }
    USERS {
        int id PK
        varchar username
        varchar password_hash
        varchar full_name
        int role_id FK
        int team_id FK
        timestamp created_at
    }
    DATA_RECORDS {
        int record_id PK
        varchar metric_name
        decimal value
        enum status
        int agent_id FK
        int team_id FK
        timestamp created_at
    }
```

`data_records.status` is one of: `pending` · `in_progress` · `completed`.

## What's not built yet

- `includes/sidebar.php`, `assets/css/style.css`, `assets/js/{app,auth}.js` — empty stubs, unused
- Reassigning a record's agent/team after creation (deliberately out of scope — see `CHANGELOG.md`)
- DataTables/pagination upgrade for the records table (optional, not yet requested)
- Production hardening (env-based config, CSRF tokens, HTTPS/secure cookies, rate limiting) — see
  `CHANGELOG.md` for the full list; this project is currently local-dev only

For the full history of what was built, when, and how it was verified, see **[CHANGELOG.md](CHANGELOG.md)**.
