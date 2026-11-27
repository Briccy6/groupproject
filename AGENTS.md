# PeopleCore HRMS — Employee Management System

Plain PHP 8 + MySQL (MariaDB) app, no framework. Served from XAMPP at `http://localhost/project/`.

## Stack & environment
- PHP 8.2 CLI: `C:\xampp1\php\php.exe`
- MySQL/MariaDB 10.4 on port **3307**, user `root`, no password — see `config/database.php`
- Database: `employee_management`
- Apache docroot: `C:\xampp1\htdocs\project`

## Database setup / reseed
```
C:\xampp1\php\php.exe database\seed.php
```
Idempotent: creates/migrates schema (`database/schema.sql`) and seeds demo data only when missing.
Preserves existing client records. Never deletes client data.

## Demo accounts (created by seeder)
- `admin@demo.rw` / `admin123` — Super Administrator
- `hr@demo.rw` / `hr12345` — HR Manager
- `employee@demo.rw` / `emp12345` — Employee (self-service, linked to a staff record)

## Structure
- `includes/` — layout (`header.php`/`footer.php`), `functions.php` helpers, `auth_check.php`
- `employees/` — staff CRUD + profile (`_form.php`, `_save.php` shared partials)
- `payroll/` — salary records, printable `slip.php`, `mark.php` status changes
- `attendance/` — daily register + monthly filters/summary
- `leave/` — requests, apply form, approve/reject
- `reports/` — standalone print-friendly payroll/attendance/directory
- `admin/` — users & roles, departments, positions, leave types, activity log
- `assets/` — custom CSS/JS (no Bootstrap)
- `database/` — `schema.sql`, `seed.php`
- `uploads/employees/` — profile photos (scripts disabled via .htaccess)

## Conventions
- All output escaped with `e()`; all queries prepared statements.
- Roles: `admin` > `hr` > `employee`. Employee role is scoped to its linked
  `employees.user_id` record via `scoped_employee_id()`.
- Currency: RWF (`rwf()` helper). Salaries: gross = basic + allowances, net = gross − deductions.
- Activity logged via `log_activity()` into `activity_logs`.
- Seeded employees have `@demo.rw` emails and notes "Demonstration record - fictional data".
