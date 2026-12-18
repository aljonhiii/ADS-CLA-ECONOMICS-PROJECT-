# BSE-SPMS | Class, attendance and grade management

We built this PHP and MySQL project for the BS Economics program at Western Mindanao State University. Instructors manage their class rosters, attendance, grading components and final grades. The Dean and authorized staff can review reports and manage accounts. The portal also includes notifications, CSV exports, a guided tour and a [developer showcase](includes/dev_showcase.php).

## Local setup

Use PHP 8.2 with PDO MySQL, Apache and MariaDB or MySQL. XAMPP works. Start Apache and MySQL, then run these commands in PowerShell from the XAMPP `htdocs` folder.

```powershell
git clone https://github.com/aljonhiii/ADS-CLA-ECONOMICS-PROJECT-.git ads_client
Set-Location ads_client
Copy-Item .env.example .env
```

Set the local database connection in `.env`, keep `APP_DEBUG=false` and set `APP_BASE_PATH=/ads_client`. Keep the file private. For the Postman demo alone, skip the manual imports and follow the isolated setup below.

For a **fresh local browser installation**, import these files in phpMyAdmin in order. The first two target `academic_management_db`. Use a separate local database server if that name is already in use.

1. `schema/schema.sql` creates the database and tables.
2. `schema/seed.sql` adds local sample accounts and classes.
3. Select `academic_management_db` and import `schema/migrations/001_reporting_views.sql`.
4. Import `schema/migrations/002_admin_rbac.sql` to set up administrator profiles and permissions.

Open [the local portal](http://localhost/ads_client/). For an existing installation, back up the database and apply only missing migrations. Skip the seed. The fresh schema already includes notification recipients. Use `20261125_user_notifications.sql` only on older schemas missing both recipient and actor columns.

## Postman Desktop

Start the isolated demo from the project folder with PHP on your PATH and a local database account that can create databases and users, grant permissions and create triggers.

```powershell
.\tests\run_validation.ps1 -Desktop -Php (Get-Command php).Source
```

Import the [collection](postman/ADS.postman_collection.json) and [environment](postman/ADS.postman_environment.json). Follow the [sign-in and testing guide](docs/api-validation.md) to set the temporary password and run all folders once. Use the **Professor Demo** folders to show real records from the synthetic database.

The final Desktop run passed **335/335 assertions across 167 requests**. All **38 SQL checks** and **34 persistence and audit checks** passed. See the [SQL inventory](docs/sql-inventory.md) and [manual checks](docs/manual-verification.md) for more detail.
