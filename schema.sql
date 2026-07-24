-- ============================================================
-- Dashboard RBAC System - Phase 1 Database Schema
-- Target: MySQL 5.7+/MariaDB (XAMPP default)
-- ============================================================

CREATE DATABASE IF NOT EXISTS dashboard_rbac
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE dashboard_rbac;

-- Clean slate (safe for local dev re-runs)
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS data_records;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS teams;
DROP TABLE IF EXISTS roles;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- ROLES
-- ------------------------------------------------------------
CREATE TABLE roles (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    role_name   VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT INTO roles (id, role_name) VALUES
    (1, 'admin'),
    (2, 'team_lead'),
    (3, 'agent');

-- ------------------------------------------------------------
-- TEAMS
-- ------------------------------------------------------------
CREATE TABLE teams (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    team_name   VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT INTO teams (id, team_name) VALUES
    (1, 'Team Alpha'),
    (2, 'Team Beta');

-- ------------------------------------------------------------
-- USERS
-- team_id is nullable because admins/ops_managers are not tied
-- to a single team.
-- ------------------------------------------------------------
CREATE TABLE users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(50) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    full_name       VARCHAR(100) NOT NULL,
    role_id         INT NOT NULL,
    team_id         INT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
    CONSTRAINT fk_users_team FOREIGN KEY (team_id) REFERENCES teams(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- Test users. All passwords are: Password123!
-- Hash generated with PHP password_hash('Password123!', PASSWORD_DEFAULT)
-- Regenerate locally if you change the password - see note at bottom of file.
INSERT INTO users (username, password_hash, full_name, role_id, team_id) VALUES
    ('admin1',  '$2y$12$4gwnBhXEgMBq1OvXXWEfYO0eISPGKmXN2RlAC/jpdynYz2LF7bnwm', 'Alice Admin',   1, NULL),
    ('tlead1',  '$2y$12$4gwnBhXEgMBq1OvXXWEfYO0eISPGKmXN2RlAC/jpdynYz2LF7bnwm', 'Tom Leadford',  2, 1),
    ('tlead2',  '$2y$12$4gwnBhXEgMBq1OvXXWEfYO0eISPGKmXN2RlAC/jpdynYz2LF7bnwm', 'Tina Leadson',  2, 2),
    ('agent1',  '$2y$12$4gwnBhXEgMBq1OvXXWEfYO0eISPGKmXN2RlAC/jpdynYz2LF7bnwm', 'Andy Agent',    3, 1),
    ('agent2',  '$2y$12$4gwnBhXEgMBq1OvXXWEfYO0eISPGKmXN2RlAC/jpdynYz2LF7bnwm', 'Amy Agentson',  3, 1),
    ('agent3',  '$2y$12$4gwnBhXEgMBq1OvXXWEfYO0eISPGKmXN2RlAC/jpdynYz2LF7bnwm', 'Aaron Agentile',3, 2),
    ('agent4',  '$2y$12$4gwnBhXEgMBq1OvXXWEfYO0eISPGKmXN2RlAC/jpdynYz2LF7bnwm', 'Ana Agentford', 3, 2);

-- ------------------------------------------------------------
-- DATA_RECORDS
-- Linked to the owning agent (users.id) and their team, so
-- role-based filtering can use either FK depending on role.
-- ------------------------------------------------------------
CREATE TABLE data_records (
    record_id   INT AUTO_INCREMENT PRIMARY KEY,
    metric_name VARCHAR(100) NOT NULL,
    value       DECIMAL(10,2) NOT NULL,
    status      ENUM('pending', 'in_progress', 'completed') NOT NULL DEFAULT 'pending',
    agent_id    INT NOT NULL,
    team_id     INT NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_records_agent FOREIGN KEY (agent_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_records_team FOREIGN KEY (team_id) REFERENCES teams(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO data_records (metric_name, value, status, agent_id, team_id) VALUES
    ('Calls Handled',   45.00, 'completed',   4, 1),  -- agent1
    ('Calls Handled',   38.00, 'in_progress', 5, 1),  -- agent2
    ('Calls Handled',   52.00, 'completed',   6, 2),  -- agent3
    ('Calls Handled',   29.00, 'pending',     7, 2),  -- agent4
    ('Customer Rating',  4.70, 'completed',   4, 1),
    ('Customer Rating',  4.20, 'pending',     5, 1),
    ('Customer Rating',  4.90, 'completed',   6, 2),
    ('Customer Rating',  3.80, 'in_progress', 7, 2);

-- ============================================================
-- NOTE: To generate a fresh bcrypt hash for test accounts, run
-- this from the project root:
--   php -r "echo password_hash('Password123!', PASSWORD_DEFAULT);"
-- and replace the password_hash values above.
-- ============================================================
