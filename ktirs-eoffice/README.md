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
| 2 | e-Memo core, extended to all directorate activities (memos, internal letters, reports, payment vouchers, store requisitions): compose, drafts, inbox/sent, movement log, minute, forward, return, approve, cc, confidentiality, urgency, directorate registers, notifications | **Done** |
| 3 | Signatures and PDFs: signature pad/upload, PIN, signed PDF with letterhead, stamp, QR verification, locking | **Done** |
| 4 | Staff records and postings: HR registers every staff member, ICT creates the linked login; postings/redeployments with handover of open items | Next |
| 5 | Registry: incoming correspondence, acknowledgment slip, outgoing dispatch | |
| 6 | File registry: files, attaching documents, legacy uploads, file requests | |
| 7 | Circulars, HR requests, reports, full audit log with exports | |
| 8 | Stores: inventory, receipts, issues against approved store requisitions | |
| 9 | Department modules: Accounts/Finance, ICT, Transport, Legal, Tax Audit and Compliance, Road Taxes, Revenue Administration | |
| 10 | Hardening and deployment: security review, 2FA (TOTP) for EC/ED/Directors, backups, `DEPLOY.md`, `USER-GUIDE.md` | |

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

## What Phase 2 contains

One document engine serves every directorate activity. Each document belongs to the directorate and
department of the person it is written for, and carries a reference such as `KTIRS/DIRA/PV/2026/0001`
(type codes: MEMO, LTR internal letter, RPT report, PV payment voucher, SRQ store requisition).

- **Compose**: type, To, optional "through" chain, cc, urgency (Normal / Urgent / Very Urgent),
  confidential flag, rich text (sanitised), attachments, a covering minute, and a link to an earlier
  document. Vouchers have payee, bank, account, budget head and priced lines with a total; store
  requisitions have the store, a "needed by" date and quantity lines; reports have a period.
  Drafts can be saved, edited and deleted. A secretary/PA with a delegation can write for their principal.
- **Routing** (`app/Services/Routing.php`): a flexible movement log, not a fixed chain. A user may send to their
  own directorate, any Director (directorate head), HR, and anyone of higher rank; the EC and EDs may send to
  anyone (rules in `config/eoffice.php` → `routing`). The next recipient is suggested from the through chain,
  then by rank (Staff → HOD or Director → supervising ED → EC).
- **Actions by the holder** (`app/Services/DocumentWorkflow.php`): minute and forward; approve (Director and
  above, optionally forwarding for higher approval; the EC's approval is final); return to anyone earlier in the
  trail with a reason; request clarification; reject with a reason; mark as noted; close and file. People copied,
  and earlier handlers, may add comments. The author can recall it until the first recipient opens it.
  Every movement records from, to, action, minute, time, IP address and "on behalf of".
- **Lists**: inbox (most urgent, then longest waiting), sent (with where each item is now), drafts,
  copied to me, search with filters, and a **directorate register** for heads of directorates/departments and the
  supervising ED (non-confidential items of their units; switch off in `config/eoffice.php` → `registers`).
- **Visibility** (`app/Policies/DocumentPolicy.php`): the trail, the EC, people copied and active delegates.
  Confidential documents: the trail and the EC only (no cc, delegates, admins or registers), plus any user
  explicitly given "audit confidential documents". An EC view from outside the trail is logged.
- **Notifications**: bell with unread count, notifications page, and email (per user, on by default) sent
  through the database queue; a weekday 07:30 reminder for anything held longer than the SLA (working days,
  excluding weekends and the public holidays listed in Settings).
- **Dashboard**: live counts, the items awaiting you, and for the EC/EDs pending and overdue per directorate
  and the longest overdue items.

## What Phase 3 contains

- **Signatures** (My profile → Signature and signing PIN): draw on screen (finger, mouse or stylus) or upload a
  photo/scan. Images are re-encoded to a clean PNG, scaled, and the white paper background removed. Stored privately.
- **Signing PIN**: 6 digits, set with the current password; weak PINs (111111, 123456…) refused. Signing needs the PIN
  or the password; five wrong tries block signing for 15 minutes and are logged.
- **Approval = signature**: approving needs a signature on file and the PIN/password. A delegate cannot approve for
  their principal (they can still minute, forward and return). The author may also sign when sending.
- **Signed PDFs** (`app/Services/DocumentPdfService.php`, `resources/views/pdf/document.blade.php`): letterhead, document
  details, voucher/requisition lines, body, author and approver signatures, the office stamp on the EC's final approval
  (the uploaded stamp image, or a printed "APPROVED" box when none is uploaded), the minute trail, and a footer on every
  page with the verification code and QR code. Each signature creates a new stored version with its own code and a
  SHA-256 fingerprint; earlier versions remain downloadable. Unsigned documents print as a watermarked working copy.
- **Locking**: from the first signature the content is locked and cannot be recalled; changes need a new document
  referring to it.
- **Verification** (`/verify`): enter or scan the code. Public mode shows reference, date, signatories and status
  (signatories of confidential documents only to staff who may read it); login mode requires sign-in (Admin → Settings).
  Anyone can upload a PDF to check it is byte-for-byte the signed file. A superseded version says a later one exists.
  QR links use `APP_URL`, so set it to the live address before signing anything in production.

## Scheduler (cron)

The queue and the daily reminders run from one cron entry (no long-running worker needed):

```
* * * * * cd /path/to/ktirs-eoffice && php artisan schedule:run >> /dev/null 2>&1
```

Locally, `php artisan schedule:work` does the same.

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
database/seeders/                      roles, placeholder directorates, Super Admin, DEMO users and sample documents
app/Enums/{DocumentType,DocumentStatus,Urgency,MovementAction}.php
app/Models/{Document,DocumentMovement,DocumentItem,DocumentRecipient,Attachment}.php
app/Services/{Routing,DocumentWorkflow}.php   who may send to whom; every action on a document
app/Policies/DocumentPolicy.php        who may see and act
app/Support/{ReferenceNumber,WorkingDays,HtmlBody,Attachments}.php
app/Notifications/                     document activity and overdue reminders
app/Console/Commands/SendOverdueReminders.php, routes/console.php (schedule)
app/Services/{DocumentSigner,DocumentPdfService}.php   signing, stored PDF versions, QR codes
app/Support/{SignatureImage,SigningGuard}.php          signature image cleaning; PIN/password check and lockout
app/Http/Controllers/{SignatureController,DocumentPdfController,VerifyController}.php
resources/views/layouts/app.blade.php  sidebar layout
tests/                                 feature and unit tests
```
