# Academic Class, Attendance & Grade Management System (`BSE-SPMS`)

## Academic submission and Postman Desktop

Use PHP with PDO MySQL and a local MySQL or MariaDB server. Configure a private `.env` from `.env.example`. From PowerShell at the repository root, run `.\tests\run_validation.ps1 -Desktop -Php (Get-Command php).Source` once per fresh demo. This creates a separate synthetic schema, applies reporting views and admin RBAC, and starts a restricted loopback server. Leave the group database and its seed files alone.

Follow the [Desktop setup, sign-in and evidence guide](docs/api-validation.md) for the 167-request collection. The Dean can read `GET /api/records.php?resource=students`. Instructor `prof_smith` can read `GET /api/records.php?resource=roster&class_id=1`. Use the two **Professor Demo** folders for live reads.

The 166-request Desktop run passed 332/333 assertions and 34/34 persistence and audit checks. The revised collection checks email on the instructor roster and verifies the privacy of the CSV. Its Desktop rerun is pending.

A role-based academic portal for **Western Mindanao State University — BS Economics (College of Liberal Arts)** built with **PHP 8.0+**, **MySQL / MariaDB (InnoDB)**, and vanilla **CSS / JavaScript** (no Python, Node.js runtime, or external OCR dependencies required).

---

## 📋 Table of Contents
1. [What Changed & New Features](#-what-changed--new-features)
2. [Database Schema Changes & Migrations](#-database-schema-changes--migrations)
3. [Prerequisites](#-prerequisites)
4. [Step-by-Step Setup Guide](#-step-by-step-setup-guide)
5. [Updating an Existing Installation](#-updating-an-existing-installation)
6. [Default Credentials](#-default-credentials)
7. [CSV Exports & APIs](#-csv-exports--apis)
8. [Documentation & Verification References](#-documentation--verification-references)

---

## 🚀 What Changed & New Features

### 1. System Administrator & Database-Enforced RBAC (Dean)
- Added **System Administrator** (`dean/administrators.php`) to the Dean sidebar (`includes/sidebar.php`) for database assurance and least-privilege access control.
- **4-Step Account Provisioning Wizard Modal (`#adminAccountWizardModal`):**
  1. **Step 1 — Admin Profile:** Full name, role/title (with quick-fill chips), and optional email with live format and duplicate validation.
  2. **Step 2 — Credentials:** Unique username validation, live password strength meter with 4-rule checklist (`8+ chars`, `Letter`, `Number`, `Upper/Symbol`), show/hide toggles, and live confirm-password matching.
  3. **Step 3 — RBAC Access:** Toggle **Full Access (Super Administrator)** or select individual checkboxes strictly mapped to current admin capabilities (`View Executive Dashboard`, `View Student Directory`, `View Subjects & Rosters`, `View Class Offerings`, `View Faculty & Records`, `Add & Manage Faculty`, `View Attendance Logs`, `View Gradebook Audit`, `System Administrator & RBAC`), plus quick role templates.
  4. **Step 4 — Review & Submit:** Summary preview with one-click section edit links before committing.
- **Live Server-Side Enforcement & Safeguards:**
  - Enforced via `require_admin_permission()` and `has_admin_permission()` in [`includes/permissions.php`](includes/permissions.php) across all Dean pages, the sidebar, faculty write actions, and Dean CSV exports (`api/export_*.php`).
  - Scoped admins automatically land on their first permitted page upon login and receive HTTP `403` on unauthorized routes.
  - Prevents self-deactivation, revoking your own RBAC access, or removing the last active Full Access administrator.
  - Logs all `ADMIN_ACCOUNT_CREATED`, `ADMIN_ACCOUNT_UPDATED`, and `ADMIN_ACCOUNT_STATUS` events to `audit_logs`.

### 2. Interactive Spotlight Quick Tour (Dean & Professor)
- Built a zero-dependency guided onboarding tour in [`assets/js/quick-tour.js`](assets/js/quick-tour.js) and [`assets/css/tour-and-rbac.css`](assets/css/tour-and-rbac.css), accessible anytime from **Profile Menu → Quick Tour** (`includes/header.php`) and auto-prompted on first visit.
- **Smooth Animations & In-Place Optical Zoom:**
  - Guaranteed keyframe frosted fade-in/fade-out welcome intro (clean instructional bubbles, no persona/avatar).
  - 4-panel blurred and dimmed backdrop hiding everything outside the active spotlight while smoothly zooming in-place (`computeInPlaceZoom`) without shifting page layout or overlapping the sidebar.
  - Animated curved SVG motion path, glowing comet dot, and fading ghost trail frames gliding between steps.
  - Responsive across desktop, tablet, and mobile (automatically opens/closes the mobile sidebar drawer when highlighting sidebar links).
- **Complete Coverage:**
  - Dashboard tour walks through dashboard cards **and every individual permitted sidebar item**.
  - Dedicated **page-specific Quick Tours** on every Dean and Professor sidebar page, closing with a **Quick Tour Recap & Thank-You** screen.

### 3. Dean Oversight & Drill-Down Improvements
- **Clickable Subject Drill-Down ([`dean/subjects.php`](dean/subjects.php)):** Clicking any subject opens `?subject_id=<id>` displaying all **Assigned Professors & Class Offerings** and all **Enrolled Students** (with live search, Full Screen view, and graceful HTTP `404` handling).
- **Full-Screen Tables & In-Place Date Filtering ([`dean/instructor-records.php`](dean/instructor-records.php) & [`dean/instructors.php`](dean/instructors.php)):**
  - Added viewport **Full Screen** previews to both **Student Grades** and **Attendance Log** tables in `dean/instructor-records.php` and to **Faculty Directory** in `dean/instructors.php`.
  - Added **Specific Session Date** (month-grouped) and **From / To Date Range** filtering on Attendance Logs using zero-reload in-place `fetch()` updates so Full Screen mode stays active while filtering.
- **Empty Grade Display (`N/A` Instead of `INC`):** Updated [`includes/grading_scale.php`](includes/grading_scale.php), [`dean/grades.php`](dean/grades.php), [`dean/instructor-records.php`](dean/instructor-records.php), [`instructor/grades.php`](instructor/grades.php), [`instructor/finalize-grades.php`](instructor/finalize-grades.php), and [`assets/js/script.js`](assets/js/script.js) so empty/ungraded fields render muted **`N/A`** instead of green `INC`.

### 4. Instructor Grading, Attendance & Session Improvements
- **Direct Actual Final Grade Input & Finalization ([`instructor/grades.php`](instructor/grades.php)):** Instructors can now enter an optional **Actual Final Grade (%)** override per student (with live WMSU grade & Pass/Fail preview) and click **Finalize & Lock** directly via `#gradesFinalizeConfirmModal` while retaining the live **System Calculated** weighted formula column alongside it (synced with [`instructor/finalize-grades.php`](instructor/finalize-grades.php)).
- **Edit Saved Attendance Confirmation Modal ([`instructor/attendance.php`](instructor/attendance.php) & [`api/save_attendance.php`](api/save_attendance.php)):**
  - Locked attendance sessions now provide an **Edit Saved Attendance** button opening `#editAttendanceConfirmModal` (*"Are you sure you want to edit the saved attendance?"*).
  - Confirming unlocks the session for edits (with **Cancel Edit & Re-Lock**), enforces marking all enrolled students before saving (preventing partial-save locks), logs `ATTENDANCE_EDIT_UNLOCKED` / `ATTENDANCE_UPDATED` to `audit_logs`, and automatically re-locks upon save.
- **Class Sessions Modal & Validation ([`instructor/sessions.php`](instructor/sessions.php)):** Converted session scheduling into `#addSessionModal` with client/server date & time range validation (`end_time > start_time`, valid calendar dates, required `start_time` when `end_time` is set).

### 5. About the Developers — Interactive Team Showcase
- Added an editorial **"About the Devs"** interactive swipeable showcase on [`auth/login.php`](auth/login.php) ([`includes/dev_showcase.php`](includes/dev_showcase.php), [`assets/css/dev-showcase.css`](assets/css/dev-showcase.css), [`assets/js/dev-showcase.js`](assets/js/dev-showcase.js)) featuring all 6 developers with transparent cutout portraits (`assets/img/devs/`), drag/touch swipe navigation, and portfolio links.

### 6. QA Bug Fixes & Security Hardening
- **PHP 8.0 Compatibility ([`includes/write_api.php`](includes/write_api.php)):** Replaced PHP 8.1-only `array_is_list()` and `: never` so JSON `POST` requests to `save_grade.php`, `save_attendance.php`, and `save_component.php` work on XAMPP PHP 8.0+.
- **Security Headers & Login CSRF:** Added `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, and `Referrer-Policy: strict-origin-when-cross-origin` in [`includes/auth.php`](includes/auth.php); added `csrf_field()` + `verify_csrf()` and `autocomplete="current-password"` in [`auth/login.php`](auth/login.php); defaulted `APP_DEBUG=false` in `.env.example`.
- **Data Accuracy & Integrity Fixes:**
  - Fixed Cartesian multi-JOIN weight inflation in [`dean/classes.php`](dean/classes.php) using correlated subqueries.
  - Fixed Grade Outcome Distribution progress bar denominator in [`dean/dashboard.php`](dean/dashboard.php) (now totals `100%`).
  - Fixed unfiltered Class Pass Rate KPIs in [`dean/grades.php`](dean/grades.php).
  - Fixed Pending Grades count and `require_role()` include order in [`instructor/dashboard.php`](instructor/dashboard.php) and [`instructor/classes.php`](instructor/classes.php).
  - Locked grading component edits on finalized classes, prevented shrinking `maximum_score` below existing student scores, and enforced total weight `<= 100%` in [`instructor/grading-components.php`](instructor/grading-components.php) and [`api/save_component.php`](api/save_component.php).
- **Prior Milestones Preserved:** Removed Tesseract OCR / Python microservice in favor of multi-student manual enrollment (`instructor/students.php`), live row-colored rapid roll-call attendance with instant auto-scroll, mark-as-read notifications, and Full Screen toggles across core tables.

---

## 🗄️ Database Schema Changes & Migrations

The core database uses **13 base InnoDB tables** (`schema/schema.sql`), **6 reporting views** (`schema/migrations/001_reporting_views.sql`), user-targeted notification columns (`schema/migrations/20261125_user_notifications.sql`), and **3 new normalized RBAC tables** added by **`schema/migrations/002_admin_rbac.sql`**.

### New Schema Migration: [`schema/migrations/002_admin_rbac.sql`](schema/migrations/002_admin_rbac.sql)

| Table | Purpose | Key Columns & Constraints |
|---|---|---|
| **`admin_profiles`** | Stores administrator profile metadata and the unrestricted Full Access flag (separated from `users` like `students` and `instructors`). | `admin_id` (PK), `user_id` (UNIQUE FK → `users.user_id`), `full_name`, `title`, `is_full_access` (`TINYINT(1)`), `created_by` (FK → `users.user_id`), `created_at`, `updated_at` |
| **`admin_permissions`** | Canonical catalog of the 9 granular administrative permissions mapped strictly to current admin features. | `permission_id` (PK), `permission_key` (UNIQUE), `label`, `category`, `description` |
| **`user_admin_permissions`** | Normalized many-to-many junction table assigning specific RBAC permissions to custom-scoped admins. | Composite PK (`user_id`, `permission_id`), FKs → `users.user_id` (`ON DELETE CASCADE`) and `admin_permissions.permission_id` (`ON DELETE CASCADE`), `granted_by` (FK → `users.user_id`), `granted_at` |

#### Seeded RBAC Permission Keys (`admin_permissions`)
- **Overview:** `view_dashboard`
- **Academic Directory:** `view_students`, `view_subjects`, `view_classes`
- **Faculty Oversight:** `view_instructors`, `manage_instructors` *(automatically implies `view_instructors`)*
- **Oversight & Audits:** `view_attendance`, `view_grades`
- **System Administration:** `manage_admins`

> **Existing `dean` Accounts:** Running `002_admin_rbac.sql` automatically inserts a Full Access (`is_full_access = 1`) record into `admin_profiles` for every existing `users.role = 'dean'` account so existing logins keep full privileges without manual intervention.

---

## 🧰 Prerequisites

| Tool | Recommended Version | Notes |
|---|---|---|
| **XAMPP** | PHP 8.0, 8.1, 8.2, or 8.3 | Provides Apache, MySQL/MariaDB (InnoDB), and PHP 8+ |
| **Git** | 2.x+ | For cloning and version control |

*(No Python, Composer, Node.js, or Tesseract installation is required.)*

---

## 🛠️ Step-by-Step Setup Guide (Fresh Installation)

### Step 1: Clone the Repository
Clone into your XAMPP `htdocs` directory:
```powershell
cd D:\xampp\htdocs
git clone https://github.com/aljonhiii/ADS-CLA-ECONOMICS-PROJECT-.git ads_client
cd ads_client
```
*(Adjust `D:\xampp\htdocs` to `C:\xampp\htdocs` if your XAMPP is installed on `C:`.)*

### Step 2: Start Apache & MySQL
1. Open the **XAMPP Control Panel**.
2. Click **Start** next to **Apache** and **MySQL**.

### Step 3: Initialize the Database & Apply All Migrations
Run in **PowerShell** (or import these SQL files in order via `http://localhost/phpmyadmin`):
```powershell
D:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS academic_management_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content schema\schema.sql -Raw | D:\xampp\mysql\bin\mysql.exe -u root academic_management_db
Get-Content schema\seed.sql -Raw | D:\xampp\mysql\bin\mysql.exe -u root academic_management_db
Get-Content schema\migrations\001_reporting_views.sql -Raw | D:\xampp\mysql\bin\mysql.exe -u root academic_management_db
Get-Content schema\migrations\002_admin_rbac.sql -Raw | D:\xampp\mysql\bin\mysql.exe -u root academic_management_db
```
*(In Command Prompt `cmd`, you can alternatively use `<`, e.g., `D:\xampp\mysql\bin\mysql.exe -u root academic_management_db < schema\migrations\002_admin_rbac.sql`. Note: `schema/schema.sql` already includes the user-targeted notification columns for fresh setups — only run `schema\migrations\20261125_user_notifications.sql` if upgrading a database that lacks both recipient_user_id and actor_user_id.)*

### Step 4: Configure `.env`
Copy `.env.example` to `.env`:
```powershell
Copy-Item .env.example .env
```
Default `.env` values for local XAMPP:
```ini
APP_DEBUG=false
APP_BASE_PATH=/ads_client
APP_SECURE_COOKIES=false

DB_HOST=localhost
DB_PORT=3306
DB_NAME=academic_management_db
DB_USER=root
DB_PASS=
DB_CHARSET=utf8mb4
```
*(Set `APP_DEBUG=true` locally only if you want verbose database error messages and Quick Test Credentials displayed on the login page.)*

### Step 5: Launch the Application
Open your browser and navigate to:
```
http://localhost/ads_client/
```

---

## 🔄 Updating an Existing Installation

If you already have `academic_management_db` set up locally, pull the latest changes and apply the new **Admin RBAC migration** without wiping your existing data (**PowerShell**):
```powershell
git pull origin Main
Get-Content schema\migrations\002_admin_rbac.sql -Raw | D:\xampp\mysql\bin\mysql.exe -u root academic_management_db
```
If you have not yet applied the reporting views migration, run it too:
```powershell
Get-Content schema\migrations\001_reporting_views.sql -Raw | D:\xampp\mysql\bin\mysql.exe -u root academic_management_db
```
*(Or open `http://localhost/phpmyadmin`, select `academic_management_db`, and import `schema/migrations/002_admin_rbac.sql`.)*
Then do a hard refresh (`Ctrl + F5`) in your browser to load the updated CSS/JS assets.

---

## 🔑 Default Credentials

All seeded accounts use the default password: **`password123`**

| Role | Username | Password | Access Scope |
|---|---|---|---|
| **Dean (Super Admin)** | `dean` | `password123` | Full Access (all 9 RBAC permissions) |
| **Instructor (Faculty)** | `prof_smith` | `password123` | Assigned classes (`CS101`, `CS102`) |
| **Instructor (Faculty)** | `prof_johnson` | `password123` | Assigned classes (`IT201`) |

---

## 📄 CSV Exports & APIs

- **Exports (`GET`, RBAC-enforced for Dean & ownership-enforced for Instructor):**
  - `api/export_roster.php?class_id=<id>` *(requires `view_students` for Dean)*
  - `api/export_attendance.php?class_id=<id>` *(requires `view_attendance` for Dean)*
  - `api/export_grades.php?class_id=<id>` *(requires `view_grades` for Dean)*
  - `api/download_template.php`
- **AJAX Write Endpoints (`POST`, requires session cookie + `X-CSRF-TOKEN`, PHP 8.0+ JSON & form-encoded support):**
  - `api/save_grade.php`
  - `api/save_attendance.php`
  - `api/save_component.php`
  - `api/mark_notification_read.php`

---

## 📚 Documentation & Verification References

- [Local migrations](docs/local-migration.md)
- [API validation](docs/api-validation.md)
- [SQL inventory](docs/sql-inventory.md)
- [Isolated fixture and manual verification](docs/manual-verification.md)
- [Original submission and evidence](docs/submission.md)
