# KTIRS e-Office

Internal paperless office system for the **Katsina State Internal Revenue Service**: memos, letters,
files and approvals moving online between directorates.

- Laravel 12 · PHP 8.2+ · MySQL/MariaDB on cPanel (SQLite for local testing)
- Blade + Tailwind (compiled assets committed in `public/build`, so the server needs no Node) + Alpine.js
- Breeze (Blade) sign-in, `spatie/laravel-permission`, `spatie/laravel-activitylog`, `barryvdh/laravel-dompdf`
- No Redis, no websockets, no long-running workers: the queue uses the database and is processed by cron

## Build status

| Phase | Scope | Status |
|---|---|---|
| 1 | Foundation: setup, sign-in, ranks/roles, directorates/departments, user admin, layout, dashboard shell, seeders | **Done** |
| 2 | e-Memo core: compose, drafts, inbox/sent, movement log, minute, forward, return, approve, cc, confidentiality, urgency, notifications | Next |
| 3 | Signatures and PDFs: signature pad/upload, PIN, signed PDF with letterhead, stamp, QR verification, locking | |
| 4 | Registry: incoming correspondence, acknowledgment slip, outgoing dispatch | |
| 5 | File registry: files, attaching documents, legacy uploads, file requests | |
| 6 | Circulars, HR requests, reports, full audit log with exports | |
| 7 | Hardening and deployment: security review, 2FA (TOTP) for EC/ED/Directors, backups, `DEPLOY.md`, `USER-GUIDE.md` | |

## Run it locally

Requires PHP 8.2+ with `pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, and Composer. Node is only needed to change the styling.

```bash
cd ktirs-eoffice
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed      # prints the Super Admin and demo passwords ONCE: copy them
php artisan serve               # http://localhost:8000
```

Sign in with an **email or staff ID**:

| Who | Staff ID |
|---|---|
| Super Admin (ICT) | `ICT-ADMIN` (must change password at first sign-in) |
| Executive Chairman | `DEMO-0001` |
| Executive Directors | `DEMO-0002`, `DEMO-0003` |
| Directors of Directorates A–D | `DEMO-0010`, `DEMO-0013`, `DEMO-0016`, `DEMO-0019` |
| Staff (two per directorate) | `DEMO-0011`, `DEMO-0012`, `DEMO-0014` … `DEMO-0021` |
| HR officer · Registry officer · Secretary to the EC | `DEMO-0030` · `DEMO-0031` · `DEMO-0032` |

All `DEMO-` users share the demo password printed by the seeder. Demo users are only seeded outside
production (or with `EOFFICE_SEED_DEMO=true`). Deactivate them before go-live.

To start again from an empty database: `php artisan migrate:fresh --seed`.

### Tests

```bash
php artisan test                 # all tests run on in-memory SQLite
```

### Styling

KTIRS colours are the `brand` (green) and `gold` scales in `tailwind.config.js`. After changing colours or
views: `npm install && npm run build`, then commit `public/build`.

The logo at `public/images/ktirs-logo.png` is a **placeholder**. Replace that file, or upload the real logo
under Admin → Settings (stored privately and used on screens and PDF letterheads).

## What Phase 1 contains

- **Sign-in**: email or staff ID; no public registration; 5 failed attempts lock the account for 15 minutes
  (plus a wider per-IP limit); deactivated accounts refused; forced password change for temporary
  passwords; password policy (8+ characters, upper and lower case, a number); no "remember me", so the
  idle timeout (default 30 minutes, set in Settings) always applies; encrypted, HTTP-only session cookies;
  password-reset emails that do not reveal whether an address exists.
- **Ranks** (`app/Enums/Rank.php`): EC › ED › Director › HOD › Staff. Only Director and above can approve.
- **Functional roles** (`app/Support/Roles.php`): Super Admin, HR, Registry, Secretary/PA, Auditor.
  Confidential-document access is a separate permission granted to named users; admins do not have it by default.
- **Admin**: users (create, edit, deactivate/reactivate, issue a temporary password, roles), CSV bulk import
  (all-or-nothing, with a per-line error report), directorates (head Director, supervising ED, abbreviation
  used in reference numbers), departments/units, delegations with start/end dates, settings (letterhead
  details, SLA days, reference format, upload limits, idle timeout, logo and stamp), and a basic audit-log viewer.
- **Audit trail**: sign-ins, sign-outs, failed sign-ins, lockouts, password changes and every admin change
  (spatie/activitylog). Passwords and PINs are never logged.
- **Layout**: responsive sidebar (slide-out menu on phones), dashboard with per-user work tiles, an
  organisation-wide table for EC/EDs, and admin figures. Modules from later phases show a "coming in Phase N" page.
- **Files**: the private `local` disk (`storage/app/private`) is never served directly; files are streamed only by
  controllers that check permissions. No `storage:link` is needed.

## Code map

```
app/Enums/Rank.php                     ranks and their order
app/Support/Roles.php                  role and permission names
app/Support/Password.php               password policy + temporary password generator
app/Models/{User,Directorate,Department,Delegation,Setting}.php
app/Http/Middleware/                   account-active check, forced password change, security headers
app/Http/Requests/Auth/LoginRequest.php  email/staff-ID sign-in and lockout
app/Http/Controllers/Admin/            users, CSV import, directorates, departments, delegations, settings, audit log
app/Listeners/LogAuthenticationEvents.php
config/eoffice.php                     defaults (most editable in Admin → Settings)
database/seeders/                      roles, placeholder directorates, Super Admin, DEMO users
resources/views/layouts/app.blade.php  sidebar layout
tests/                                 feature and unit tests
```
