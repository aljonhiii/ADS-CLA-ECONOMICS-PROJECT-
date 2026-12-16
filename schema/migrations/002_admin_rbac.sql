-- ============================================================
-- Migration 002: Admin Profiles & Role-Based Access Control (RBAC)
-- ============================================================
-- Adds normalized InnoDB tables for fine-grained Dean/Admin RBAC
-- to support least-privilege database assurance and auditability.
-- ============================================================

-- 1. ADMIN_PROFILES — Metadata and full-access flag for admin accounts
CREATE TABLE IF NOT EXISTS admin_profiles (
    admin_id        INT             AUTO_INCREMENT PRIMARY KEY,
    user_id         INT             NOT NULL UNIQUE,
    full_name       VARCHAR(120)    NOT NULL,
    title           VARCHAR(100)    DEFAULT NULL COMMENT 'e.g. College Dean, Assistant Dean, Records Officer',
    is_full_access  TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = unrestricted full admin access',
    created_by      INT             DEFAULT NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_admin_profiles_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_admin_profiles_created_by
        FOREIGN KEY (created_by) REFERENCES users(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,

    INDEX idx_admin_full_access (is_full_access)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. ADMIN_PERMISSIONS — Catalog of granular administrative permissions
CREATE TABLE IF NOT EXISTS admin_permissions (
    permission_id   INT             AUTO_INCREMENT PRIMARY KEY,
    permission_key  VARCHAR(64)     NOT NULL UNIQUE,
    label           VARCHAR(100)    NOT NULL,
    category        VARCHAR(60)     NOT NULL,
    description     VARCHAR(255)    NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. USER_ADMIN_PERMISSIONS — Many-to-many assignment of permissions to admin users
CREATE TABLE IF NOT EXISTS user_admin_permissions (
    user_id         INT             NOT NULL,
    permission_id   INT             NOT NULL,
    granted_by      INT             DEFAULT NULL,
    granted_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id, permission_id),

    CONSTRAINT fk_uap_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_uap_permission
        FOREIGN KEY (permission_id) REFERENCES admin_permissions(permission_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_uap_granted_by
        FOREIGN KEY (granted_by) REFERENCES users(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed canonical admin permissions (strictly matching existing Admin functionalities)
INSERT INTO admin_permissions (permission_key, label, category, description) VALUES
    ('view_dashboard',     'View Executive Dashboard',      'Overview',              'Access institutional KPIs, campus pass rates, and active class summaries.'),
    ('view_students',      'View Student Directory',        'Academic Directory',    'Inspect registered students, sections, and enrollment status.'),
    ('view_subjects',      'View Subjects & Rosters',       'Academic Directory',    'View curriculum subjects, assigned professors, and enrolled student rosters.'),
    ('view_classes',       'View Class Offerings',          'Academic Directory',    'Inspect scheduled class sections, teaching load, and grading setup readiness.'),
    ('view_instructors',   'View Faculty & Records',        'Faculty Oversight',     'View faculty directory, workload, and read-only professor grade/attendance records.'),
    ('manage_instructors', 'Add & Manage Faculty',          'Faculty Oversight',     'Create professor accounts, edit faculty details, reset passwords, and toggle account status.'),
    ('view_attendance',    'View Attendance Logs',          'Oversight & Audits',    'Audit cross-departmental attendance logs, session rates, and date records.'),
    ('view_grades',        'View Gradebook Audit',          'Oversight & Audits',    'Audit student component scores, college grades, and Pass/Fail standings.'),
    ('manage_admins',      'System Administrator & RBAC',   'System Administration', 'Create and manage administrator accounts and configure RBAC permission scopes.')
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    category = VALUES(category),
    description = VALUES(description);

-- Ensure all existing dean/admin accounts have a full-access admin_profiles record
INSERT IGNORE INTO admin_profiles (user_id, full_name, title, is_full_access)
SELECT user_id,
       CASE WHEN username = 'dean' THEN 'College Dean' ELSE username END,
       'College Dean / Super Admin',
       1
FROM users
WHERE role = 'dean';
