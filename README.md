# Academic Class, Attendance & Grade Management System (`BSE-SPMS`)

A role-based academic portal built with **PHP 8+**, **MySQL / MariaDB (InnoDB)**, and vanilla **CSS / JavaScript** (no Python or external OCR dependencies required).

---

## 📋 Table of Contents
1. [What Changed & Features Improved](#-what-changed--features-improved)
2. [Prerequisites](#-prerequisites)
3. [Step-by-Step Setup Guide](#-step-by-step-setup-guide)
4. [Default Credentials](#-default-credentials)
5. [CSV Exports & APIs](#-csv-exports--apis)

---

## 🚀 What Changed & Features Improved

### 1. Removed Tesseract OCR & Python Microservice
- Removed `ocr_service/`, `start_ocr.bat`, `storage/ocr_cache/`, `tests/test_ocr_pipeline.php`, and all OCR PHP helper classes (`OcrClient`, `OcrConfig`, `OcrLogger`, `OcrCache`, `LocalTesseractEngine`, `RosterParser`, `PdfTextExtractor`, `SpreadsheetExtractor`).
- Replaced document-upload ingestion in [`instructor/students.php`](instructor/students.php) with clean **manual student enrollment** and **unenrollment**.
- Fixed the **Add Single Student** modal (`#manualAddModal`) so it opens and closes reliably.
- Updated navigation labels in [`includes/sidebar.php`](includes/sidebar.php) and [`instructor/classes.php`](instructor/classes.php) to **Class Rosters** / **Roster**.

### 2. Attendance UI/UX & Anti-Tampering Read-Only Lock
- **Live Row Color Coding:** Clicking any attendance pill (**Present**, **Absent**, **Late**, **Excused**) immediately tints the student's row (green, red, amber, or blue) with a matching left border.
- **Instant Auto-Scroll:** Clicking an attendance pill or pressing rapid roll-call shortcuts (`P`/`1`, `A`/`2`, `L`/`3`, `E`/`4`) automatically advances focus and scrolls instantly to the next visible student.
- **Read-Only Lock After Recording:** Once attendance is recorded for a session:
  - [`instructor/sessions.php`](instructor/sessions.php) marks the session as **Records Locked**, replaces **Record** with **View (Read-Only)**, and disables deletion.
  - [`instructor/attendance.php`](instructor/attendance.php) displays a lock banner, disables all status pills/radios, hides **Mark All Present** and **Save Attendance**, and blocks `POST` updates.
  - [`api/save_attendance.php`](api/save_attendance.php) rejects edits to locked sessions with HTTP `403`.

### 3. Full-Screen Mode Across Core Tables
Added a **Full Screen** toggle button (matching [`instructor/grades.php`](instructor/grades.php)) to:
- **Class Sessions** ([`instructor/sessions.php`](instructor/sessions.php))
- **Attendance Roster** ([`instructor/attendance.php`](instructor/attendance.php))
- **Class Roster** ([`instructor/students.php`](instructor/students.php))
- **Finalize Grades** ([`instructor/finalize-grades.php`](instructor/finalize-grades.php))

### 4. Grades, Notifications & Dean Oversight
- **Finalize Grades Modal:** Replaced browser `confirm()` alerts in [`instructor/finalize-grades.php`](instructor/finalize-grades.php) with the `#finalizeLockConfirmModal` pop-up for locking/unlocking final grades, plus college grade conversion (`includes/grading_scale.php`).
- **Cleaner Score Entry:** Removed the duplicate bottom **Save All Grades** button in [`instructor/grades.php`](instructor/grades.php), keeping a single **Save All Grades** button in the matrix header.
- **Notifications:** Added user notification support (`includes/notifications.php`, `api/mark_notification_read.php`, and `schema/migrations/20261125_user_notifications.sql`).
- **Dean Oversight:** Added instructor records view (`dean/instructor-records.php`) and improved `dean/instructors.php`, `dean/attendance.php`, and `dean/grades.php`.

---

## 🧰 Prerequisites

| Tool | Recommended Version | Notes |
|---|---|---|
| **XAMPP** | 8.1, 8.2, or 8.3 | Provides Apache, MySQL/MariaDB, and PHP 8+ |
| **Git** | 2.x+ | For cloning and version control |

*(No Python, Composer, Node.js, or Tesseract installation is needed to run the application.)*

---

## 🛠️ Step-by-Step Setup Guide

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

### Step 3: Initialize the Database
Run in PowerShell (or import via `http://localhost/phpmyadmin`):
```powershell
D:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS academic_management_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
D:\xampp\mysql\bin\mysql.exe -u root academic_management_db < schema\schema.sql
D:\xampp\mysql\bin\mysql.exe -u root academic_management_db < schema\seed.sql
D:\xampp\mysql\bin\mysql.exe -u root academic_management_db < schema\migrations\20261125_user_notifications.sql
```

### Step 4: Configure `.env`
Copy `.env.example` to `.env`:
```powershell
Copy-Item .env.example .env
```
Default `.env` values for local XAMPP:
```ini
APP_DEBUG=true
APP_BASE_PATH=/ads_client
APP_SECURE_COOKIES=false

DB_HOST=localhost
DB_PORT=3306
DB_NAME=academic_management_db
DB_USER=root
DB_PASS=
DB_CHARSET=utf8mb4
```

### Step 5: Launch the Application
Open your browser and go to:
```
http://localhost/ads_client/
```

---

## 🔑 Default Credentials

All seeded accounts use the default password: **`password123`**

| Role | Username | Password |
|---|---|---|
| **Dean (Admin)** | `dean` | `password123` |
| **Instructor (Faculty)** | `prof_smith` | `password123` |
| **Instructor (Faculty)** | `prof_johnson` | `password123` |

---

## 📄 CSV Exports & APIs

- **Exports (`GET`):**
  - `api/export_roster.php?class_id=<id>`
  - `api/export_attendance.php?class_id=<id>`
  - `api/export_grades.php?class_id=<id>`
  - `api/download_template.php`
- **AJAX Endpoints (`POST`, requires session cookie + `X-CSRF-TOKEN`):**
  - `api/save_grade.php`
  - `api/save_attendance.php`
  - `api/save_component.php`
  - `api/mark_notification_read.php`

## IS-0001 and IS-0002

Apply schema/migrations/001_reporting_views.sql to the application schema before using the reporting pages. For existing installations, also follow the team notification migration instructions in [Local migrations](docs/local-migration.md).

- [API validation](docs/api-validation.md)
- [SQL inventory](docs/sql-inventory.md)
- [Isolated fixture and manual verification](docs/manual-verification.md)
- [Original submission and evidence](docs/submission.md)
