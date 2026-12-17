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
| 4 | Human Resources: nominal roll, staff records and personnel files, ICT logins linked to HR records, postings/redeployments with handover, leave (apply → Director approves → HR grants), HR requests, HR overview and reports | **Done** |
| 5 | Registry: incoming correspondence (scans, camera pages, acknowledgment slip), outgoing letters, dispatch register with proof of delivery | **Done** |
| 6 | File registry: files with classification and custodian, filing documents, uploading older papers, search, file requests and movement card | **Done** |
| 7 | Circulars, reports, full audit log with exports | **Done** |
| 8 | Stores: stores and catalogue, receipts, issues against approved store requisitions, returns, transfers, adjustments and write-offs with approval, stock counts, bin cards, stores reports | **Done** |
| — | The real KTIRS structure: Directorates under EDs, Departments under Directors, the EC's units, Area Revenue Offices (18 of 21 so far) with their desks; organisation chart; structure import | **Done** |
| 9a | Revenue: monthly collection returns from every office (controller → Director Field Operations → Revenue Accounting), targets per office and tax head, performance reports, late returns | **Done** |
| 9b | Finance & Accounts: the budget by economic code (appropriation, supplementary budgets, reductions, virements, import), payment vouchers charged to budget lines, payments register with deductions at source, finance reports | **Done** |
| 9c | Tax Audit & Compliance: yearly audit plans approved by the Director, audit cases from notice to findings, objection, payment, instalments or Legal; compliance visits and enforcement; employers' annual returns; letters and reports | **Done** |
| 9d | Road Taxes: vehicle register, registration and renewals, papers and permits, drivers' licences, number plate stock, daily collections against banking, offences and fines, agents' commission, platform imports and reports | **Done** |
| 9e | Revenue Administration: taxpayers, assessments with notices, receipts from the payment platform matched to bank statements, tax clearance certificate files (the certificate itself is issued on the TCC platform), objections, refunds, reports | **Done** |
| 9f | Taxpayer Service: service desk for enquiries, complaints and requests (referral, deadlines, ratings), records of taxpayer registration on TMS (papers, the TIN TMS gave) that add taxpayers to the register, taxpayer education and outreach, reports | **Done** |
| 9g | ICT: help desk for every member of staff (deadlines by priority, technicians, ratings), equipment register with issue, repair and disposal history and a handover form, licences and renewals, reports; a Front desk unit in every Area Revenue Office | **Done** |
| 9h | Transport: vehicle requests approved by the head of unit and allocated a vehicle and driver (no clashes, no expired papers or licences), a trip authority, the fleet register with papers and services, drivers, fuel log, maintenance jobs, reports; a Transport unit under Administration | **Done** |
| 9i | Legal Services: matters in court (from Tax Audit's referrals or opened by Legal) with the court diary, sittings, judgment, appeal and recovery; requests for legal advice from any member of staff with deadlines and a signed advice; the register of the Service's agreements with renewals and notices; reports | **Done** |
| 10 | Hardening and deployment: security review, two-step sign-in (TOTP) for every account, backups with restore, system health checks, [`DEPLOY.md`](DEPLOY.md), [`USER-GUIDE.md`](USER-GUIDE.md) | **Done** |
| 11 | Management meetings: committees (chair, secretary, members, a file for the minutes); meetings called with a notice and agenda (members propose items), papers, attendance, minutes item by item approved by whoever chaired and filed; action points with an owner and a due date, followed up until done; reports | **Done** |
| 12 | Correspondence tracking for the EC's and the EDs' offices: replies we owe to letters received (due date, officer, chasers; done when the reply is dispatched) and replies we await to letters sent (a reminder; done when Registry logs their letter quoting our reference); reminders and reports | **Done** |
| 13 | Office diary for the EC's and the EDs' offices, kept by their P.A.s: appointments, meetings, events and time away, with staff invited and clashes caught; committee meetings shown by themselves; appointment requests from staff, booked or declined; the visitors register; the day's programme (PDF) and a morning notice; reports | **Done** |
| 14 | Travel on duty and imprest: requests with the invitation, the allowance worked out from editable rates by grade level (day trips: a share by kilometres and reason), recommended by the head of unit and approved by the ED (the EC for EDs, travel abroad and large estimates); the advance paid by Finance & Accounts; the report and retirement with receipts, the balance refunded or reimbursed; an approval to travel and a retirement statement (PDF); the EC's and EDs' trips in their diary; reminders and reports | **Done** |
| 15 | Internal Audit: the yearly audit programme approved by the EC; audits of units from plan to fieldwork, report and closing; audit queries to units with reply dates, replies, re-queries and referral to the EC; findings with management's response, the action agreed, evidence of it done, and verification until closed; an optional check of approved payment vouchers before Finance pays; the programme, audit report and query on the letterhead (PDF); reminders and reports | **Done** |
| 16 | Procurement and assets: purchase requests from units, recommended by the head of unit and approved within the budget line by the Director, the ED or the EC according to the sum; Procurement checks the need (supplied from Store or bought), records quotations side by side and awards (a reason if not the lowest or too few quotations; above the approved sum, back for approval); the LPO or award of contract on the letterhead (PDF); goods received by the storekeeper straight into Stores, services and works certified by the department; the payment voucher drafted for the department; the suppliers register (suspended, blacklisted); the fixed asset register (furniture, buildings, generators and more) with tags, transfers, repairs and disposal; reminders and reports | **Done** |
| 17 | HR discipline and training: queries to officers by their heads or the discipline officers, with a date to reply; the reply considered, then closed, sent for a decision or referred to a disciplinary panel with a hearing; minor penalties decided by the Director of Human Capital Management, heavier ones and cases on Directors by the EC; appeals to the EC; the officer sees only what concerns them; query, decision and appeal letters (PDF) filed in the personal file; the yearly training plan approved by the EC; requests, nominations, approval and places; attendance; reports back, with the training put on the HR record; reminders and reports | **Done** |
| 18 | HR appraisal, promotion and ID cards: the yearly appraisal opened by HR for every officer, with a self-assessment, scores on ten factors by the reporting officer, the countersigning officer's view, and the officer's signature as seen (or a disagreement settled by HR); the appraisal form (PDF); the promotion exercise: officers due by years on grade, with their appraisal scores, open cases, penalties and the examination, recommended by HR and approved by the EC, then put on the records with a promotion letter (PDF); staff ID cards asked for, approved, printed with the photo and a QR code, handed over, replaced, renewed and withdrawn, with a public page to check a card; reminders and reports | **Done** |
| 19 | Letters and records: standard letter and memo templates with the writer's details filled in and blanks to complete before sending; outgoing letters emailed with copies (cc), the enclosures within a size limit, a log of every email and *Email again*; the text of attachments and scans read so they can be searched (OCR when Tesseract is installed); one search across documents, files, papers, dispatches, circulars, meetings, staff, taxpayers and the case registers, each by its own access rules; retention rules by kind of file, closed files due listed for review, the archive with box and shelf, and destruction only on a list approved by the EC, with a certificate (PDF); a weekly reminder | **Done** |
| 20 | Public Relations and Security: requests to PR from any unit; press releases drafted, approved by the EC (or the head of PR, by setting), issued with a signed release on the letterhead (PDF), withdrawn if need be; publicity campaigns approved by the EC, with their calendar items and a report at the end; the publication calendar by month; media coverage with tone and responses; the gate log of visitors, vehicles and contractors; gate passes for property leaving the premises, approved by the head of unit and checked out and back at the gate (PDF); incident reports from any member of staff, investigated and closed by the head of Security (PDF); the keys register with keys signed out and due back each evening; reminders and reports | **Done** |
| 21 | Non-tax revenue and planning: the register of MDAs that collect fees for the State, with their revenue items, contact and desk officer; their monthly (or quarterly) returns, checked by a second officer and queried if need be; returns outstanding by MDA, reminder letters on the letterhead (PDF) and a follow-up log of calls, visits and letters; the annual plan, its activities by unit approved by the EC (PDF), and quarterly progress reported by the heads of units; requests for data from units and from outside the Service, with approval before data leaves the Service; one page of figures for the EC (revenue, non-tax revenue, the plan and office work), with CSV and PDF; reminders and reports | **Done** |
| 22 | Finishing touches and go-live checks: a strict content security policy (no inline scripts); the EC's P.A. keeps the EDs' diaries too; ICT equipment disposed of only after approval (the EC, by setting the ED or the Director); Revenue Accounting's payments into the State account by month and revenue head, a monthly schedule certified by the Director and sent to the Accountant-General, and its acknowledgment; text message (SMS) alerts for what cannot wait, by opt-in; the whole suite and the demo data checked on MySQL/MariaDB | **Done** |
| 23 | The look of the earlier KTIRS-DAS system: the staff ID card in its portrait design (front and back, blue bands, photo, staff ID number, Directorate, department and unit, employment date, expiry, blood group, card number; on the back the terms, emergency contact, QR check, address and the Executive Chairman's signature), with its colours, wording and signature as settings and a preview on the card's page; blood group on the HR record; the sidebar with the person's card and office, a trail and a large title on every page, the dashboard banner, figures with icons and quick actions, the split sign-in page, and the Inter font served by the e-Office | **Done** |
| 24 | Attendance: clocking in and out (from the dashboard or *Attendance*), working hours 08:00–16:00 with 15 minutes' grace, lateness and leaving early recorded; each working day closed after hours (absent, on leave, on confirmed outside duty or approved travel; weekends and public holidays skipped); officers explain, HR decides (excused, outside duty, a day of leave, warned, query, no further action); official duty outside the office confirmed by the head; days recorded or corrected by HR or the head; daily and monthly registers (CSV, PDF) and a summary by officer | **Done** |
| 25 | Directives and tasks: directives from the EC, EDs, Directors and heads of units (or their P.A.s) to officers under them, with urgency, a due date and papers; each officer's part acknowledged on opening, worked with progress, reported done with evidence and accepted or returned by the issuer, the directive completed when every part is accepted; officers added, the date changed, closed or withdrawn; a part passed on as a task; tasks kept for oneself or given to officers under one, on a board (to do, in progress, for review, done) or a list, with comments, evidence, review, reassigning and cancelling; a report by officer (completed, finished late, overdue now, on time; CSV); daily reminders | **Done** |
| 26 | Intelligence & Investigation (IIU, a unit of the EC's office): information from any member of staff, with the name kept from investigators if asked, opened as a case or filed by the head; restricted, confidential or secret cases seen only by the EC, the lead, the people named and (by marking) the head and intelligence officers, never through a delegation or by the member of staff a case is about; investigation, review, close with an outcome, shelve, reopen; evidence with its chain of custody; field reports and findings reviewed by the head; escalations to staff (with read access) or bodies outside; notes, papers kept out of search, a history of every step and every opening; a case brief PDF; a report; daily reminders | **Done** |
| 27 | Internal Audit risk register (likelihood × impact, a heat map, controls and their rating, mitigation with a target date, residual rating, reviews on a timetable set by the level, linked to audits and findings, a snapshot report); working papers in Internal Audit and Tax Audit (objective, work done, results, conclusion, papers; reviewed by the lead or a manager, who is never the preparer; by default every paper must be reviewed before the report or the findings go out); HR confirmation of appointment (the officers due, a report from the head with scores and a recommendation, HR's recommendation, approval by the EC or the Director, the letter, the record updated, extension of probation); reminders | **Done** |
| 28 | Planning key performance indicators (target, unit and officer answerable, monthly, quarterly or yearly readings with achievement in green, amber or red, readings due and late) and research projects (proposal, approval, work, report and acceptance, findings sent to management); revenue forecasts by tax head (started from last year's collections with a growth rate, low, expected and high cases, approval, compared with collections through the year); asset maintenance log for fixed and ICT assets (services, repairs and inspections, cost, service interval and next service, a board of services due); document version history (each version kept, word-by-word comparison, put a draft back to an earlier version, the author revises a returned document); reminders | **Done** |
| 29 | Bringing the old KTIRS-DAS records across: `php artisan legacy:import` reads the old database (trial run by default, `--commit` to keep), matches the office structure (with a map file for what does not match), and brings staff records with photos and next of kin, logins (new temporary passwords, never the old ones; HR, ICT and audit roles carried), staff history, ID cards (old QR codes still check), leave granted, attendance, directives, tasks, memos and incoming letters with their trails and attachments; can be run again without doubling anything; lists what stays in the old system | **Done** |
| 30 | Fingerprint clocks (ZKTeco) at the gate of headquarters and each area office: the clocks send each clock-in to the e-Office as it happens (ADMS "cloud server"), or HR uploads the clock's USB file; a new clock waits for ICT or HR to approve it and can be held to its office's internet address; officers are matched by file number or a device ID, clock-ins nobody owns are listed to give to an officer; the first touch is the time in, the last the time out; *Fingerprint clocks only* closes the dashboard button wherever a clock is in use; ICT and HR are told of a new or silent clock | **Done** |
| 31 | Public landing page at the e-Office address (from the earlier KTIRS-DAS portal): the Service, the Governor, the Executive Chairman and the Executive Directors, the directorates, departments, units and area offices, the online portals, tax assistance that points taxpayers to the right portal, contact details and a Staff login button; settings brought across from the old system: State Government name, landing page text, pictures (State Government logo, banner, sign-in photo), wrong passwords allowed, minutes sign-in stays paused, shortest password; *Broadcast a notice* to everyone or a directorate, department or rank | **Done** |

**Installing on the live server:** see [`DEPLOY.md`](DEPLOY.md). **Using it:** see [`USER-GUIDE.md`](USER-GUIDE.md).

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
| Executive Directors: Revenue Operations, Corporate Service, Standard & Compliance, Digital & Statistics | `DEMO-0002`, `DEMO-0003`, `DEMO-0004`, `DEMO-0005` |
| Directors: Field Operations, Personal Income Tax, Admin & General Services, Finance & Accounts | `DEMO-0010`, `DEMO-0013`, `DEMO-0016`, `DEMO-0019` |
| Staff (two per department) | `DEMO-0011`, `DEMO-0012`, `DEMO-0014` … `DEMO-0021` |
| Area Revenue Controller, Funtua · officer on the Funtua collections desk | `DEMO-0040` · `DEMO-0041` |
| HR officer · Registry officer · Secretary to the EC | `DEMO-0030` · `DEMO-0031` · `DEMO-0032` |
| Storekeeper (Main Store) | `DEMO-0035` |
| Revenue Accountant (Revenue Accounting) | `DEMO-0036` |
| Accounts officer (Finance & Accounts) | `DEMO-0037` |
| Director, Tax Audit & Compliance · Tax auditor | `DEMO-0038` · `DEMO-0039` |
| Legal Services: Director (manager; takes tax cases referred to Legal) · legal officers | `DEMO-0042` · `DEMO-0059`, `DEMO-0060` |
| Director, Road Taxes · road tax officer (headquarters) · road tax officer (Funtua) | `DEMO-0043` · `DEMO-0044` · `DEMO-0045` |
| Tax administration: Director, Personal Income Tax (manager) · tax officer (headquarters) · tax officer (Funtua) | `DEMO-0013` · `DEMO-0046` · `DEMO-0047` |
| Taxpayer service: Director (manager) · officer at the desk at headquarters · front desk officer (Funtua) | `DEMO-0048` · `DEMO-0049` · `DEMO-0050` |
| ICT: Director (manager) · ICT officers (technicians) | `DEMO-0051` · `DEMO-0052`, `DEMO-0053` |
| Meetings: chair and secretary of the Executive Management Committee · chair and secretary of the AGSD management meeting | `DEMO-0001`, `DEMO-0032` · `DEMO-0016`, `DEMO-0017` |
| Correspondence: P.A. to the EC (replies of the EC's office) · Director, Field Operations (has a reply overdue) · P.A. to the ED, Revenue Operations (waiting for a reply) | `DEMO-0032` · `DEMO-0010` · `DEMO-0033` |
| Diary: P.A. to the EC (the EC's diary, requests, visitors) · P.A. to the ED, Revenue Operations · Director, Personal Income Tax (an appointment request waiting) · Registry (visitors at the front desk) | `DEMO-0032` · `DEMO-0033` · `DEMO-0013` · `DEMO-0031` |
| Travel: Director, Field Operations and Director, Personal Income Tax (requests to recommend) · ED, Revenue Operations (to approve) · Accounts officer (advances and retirements) · Funtua officer (a retirement overdue; a day trip) · Director, Administration & General Services (sets the travel rates) | `DEMO-0010`, `DEMO-0013` · `DEMO-0002` · `DEMO-0037` · `DEMO-0041` · `DEMO-0016` |
| Transport: Director of Administration (manager) · Head of Transport (manager) · transport officer · drivers | `DEMO-0016` · `DEMO-0054` · `DEMO-0055` · `DEMO-0056` to `DEMO-0058` |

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

The KTIRS logo is bundled at `public/images/ktirs-logo.png` and `public/favicon.ico`. It is used on screens and on
PDF letterheads. Another logo can be uploaded under Admin → Settings; it is stored privately and used instead.

## What Phase 1 contains

- **Sign-in**: email or staff ID; no public registration; 5 failed attempts lock the account for 15 minutes
  (plus a wider per-IP limit); deactivated accounts refused; forced password change for temporary
  passwords; password policy (8+ characters, upper and lower case, a number); no "remember me", so the
  idle timeout (default 30 minutes, set in Settings) always applies; encrypted, HTTP-only session cookies;
  password-reset emails that do not reveal whether an address exists.
- **Ranks** (`app/Enums/Rank.php`): EC › ED › Director › HOD › Staff. Only Director and above can approve.
- **Functional roles** (`app/Support/Roles.php`): Super Admin, HR, Registry, Secretary/PA, Auditor.
  Confidential-document access is a separate permission granted to named users; admins do not have it by default.
- **Admin**: users (edit, deactivate/reactivate, issue a temporary password, roles; since Phase 4 a login is
  only created from an HR record, see below), directorates (head Director, supervising ED, abbreviation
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
- **Official papers** (`app/Support/Letterhead.php`, `resources/views/pdf/{letter,memo,voucher}.blade.php`): documents
  print on the Service's own papers, as on its samples.
  - *Letters* (internal letters and outgoing letters) on the letter paper: the seal, KATSINA STATE / INTERNAL REVENUE
    SERVICE, the address, email and GSM, a rounded double frame with a maroon band naming the office the letter comes
    from, Our Ref / Your Ref / Date, the addressee (with *u.f.s.* for the officer it goes through), the underlined
    subject, the signature ("For: Executive Director …" style designation) and the slogan under the frame.
  - *Memos* as an INTERNAL MEMO: the seal, the Service's name, the directorate and department under it, To / Through /
    From / Subject / Date, the body, the signature (name in capitals, designation in bold italic) and the minutes
    officers wrote on it as it passed.
  - *Payment vouchers* on the KTT 44 form: the payee, Date / Detailed description of service / Rate / Amount (₦ and k),
    the amount in words, the two certificates, the officers who prepared and checked it, the accounting officer in
    charge (the head of Finance & Accounts) and the accounting officer (the final approver), the cheque, account and
    bank, and the boxes for the voucher number, date and classification codes. The economic code is the voucher's
    budget line; the other codes are set in *Admin → Settings → Finance*. Page 2 is the voucher's record in the
    e-Office (approvals, minute trail, payments).
  - The band names the department (e.g. ADMINISTRATION & GENERAL SERVICES DEPARTMENT); *Admin → Settings →
    Organisation → Letterhead band* can name the ED's directorate instead. The EC's and EDs' own offices print
    OFFICE OF THE EXECUTIVE CHAIRMAN / OFFICE OF THE EXECUTIVE DIRECTOR, …. The address, email, GSM and slogan are
    settings too. Notices and slips (assessment notices, tax audit letters, payment records, travel papers …) carry
    the same head with their department's band.
- **Signed PDFs** (`app/Services/DocumentPdfService.php`, `resources/views/pdf/document.blade.php` for the other
  types): letterhead, document details, voucher/requisition lines, body, author and approver signatures, the office stamp on the EC's final approval
  (the uploaded stamp image, or a printed "APPROVED" box when none is uploaded), the minute trail, and a footer on every
  page with the verification code and QR code. Each signature creates a new stored version with its own code and a
  SHA-256 fingerprint; earlier versions remain downloadable. Unsigned documents print as a watermarked working copy.
- **Locking**: from the first signature the content is locked and cannot be recalled; changes need a new document
  referring to it.
- **Verification** (`/verify`): enter or scan the code. Public mode shows reference, date, signatories and status
  (signatories of confidential documents only to staff who may read it); login mode requires sign-in (Admin → Settings).
  Anyone can upload a PDF to check it is byte-for-byte the signed file. A superseded version says a later one exists.
  QR links use `APP_URL`, so set it to the live address before signing anything in production.

## What Phase 4 contains

**Rule: no login without an HR record.** HR registers every staff member; ICT then creates the login from that
record. Name, staff ID (= file number), rank, designation and posting are kept on the HR record and copied to the
login whenever HR saves it, so ICT cannot change them. ICT keeps the email, roles, notifications and active switch.

- **Nominal roll** (Human Resources → Nominal roll): search and filter by status, directorate, department, rank,
  gender, employment type, grade band and "has a login"; CSV export. HR sees everyone; EC/EDs and holders of the
  *view staff records* permission see everyone read-only; a Director or Head of Department sees their own unit.
- **Staff record**: identity and passport photo (re-encoded, stored privately), personal details, employment (type,
  cadre, grade level/step, e-Office rank, designation, appointment and confirmation dates), pension (PFA, RSA PIN)
  and salary account. Tabs for next of kin and qualifications; career history (promotions update grade, designation
  and rank and keep a before/after record; trainings, commendations, queries, etc.); leave; and the **personnel file**
  (scanned appointment letters, certificates, etc.). Personal details, pension, bank and the personnel file are seen
  only by HR and the staff member.
- **Bulk import** of existing staff from CSV (download the template on the import page): all-or-nothing with a
  per-line error report. Required: file number, surname, first name, gender, rank.
- **Status changes** (suspended, retired, resigned, dismissed, deceased, transferred out): any status other
  than *In service* closes the login straight away and ends delegations; returning to service reopens it. If the
  person holds open items, HR must name who takes them over; each moves with a recorded handover minute.
- **Logins** (Admin → Staff without accounts): ICT ticks staff and creates their logins in one go (temporary
  passwords shown once, change forced at first sign-in), or one at a time with roles. Admin → Users shows logins
  missing an HR record, which can be linked to one.
- **Postings and redeployments**: HR records the new directorate/department, effective date, letter reference,
  optional new designation/rank and whether the officer will head the unit. From the effective date (applied at
  once if today or earlier; otherwise by the nightly job) their dashboard, register and headship follow the new unit.
  Documents stay with the unit they were written in; the officer keeps access to work they wrote or handled. Their
  open items pass to the handover officer HR chose, with a minute, and the officer is notified.
- **Leave**: leave types with entitlements (by grade level where needed), gender rules, working or calendar days and
  whether a supporting document is required (Human Resources → Leave types). Staff apply under New document → Leave
  application (or My HR record → Apply for leave), seeing their balance; the application goes to their Director, who
  approves (signs) and forwards it to HR. HR checks it and presses **Grant leave**: the balance and overlaps are
  checked again, the leave register is written, the application is signed "Granted and recorded by HR" and filed,
  and the applicant is notified; the signed PDF is their leave letter, with the resumption date. HR can also record
  leave directly, cancel leave with a reason, and see the leave register (CSV) and a month calendar. Public holidays
  in Admin → Settings are skipped when counting working days. Leave cannot cross a year end.
- **HR requests** (New document → HR request): permission, excuse duty, record correction, letter request, general.
  Confidential by default and routed like any other document.
- **My HR record** (every user): own record, leave balances, leave history, postings and applications.
- **HR overview and reports**: in service, on leave today, retiring within 12 months, staff without a login, postings
  waiting, and HR items in your inbox; staff strength by directorate, rank, gender and grade band (CSV); retirements
  due within 3–36 months by age or years of service (CSV). HR is reminded monthly of retirements due within 6 months.

### Upgrading an existing install to Phase 4

```bash
php artisan migrate
php artisan db:seed --class=RolesAndPermissionsSeeder   # adds the staff-record permissions
php artisan db:seed --class=LeaveTypeSeeder             # default leave types; edit them under Human Resources → Leave types
```

Existing logins without an HR record keep working and are flagged on Admin → Users ("… without an HR record"): HR should
register them (or import them by CSV) and ICT then links each login to its record. The old Admin user CSV import
has been replaced by the HR staff import.

## What Phase 5 contains

Registry is anyone holding the *Registry/Records Officer* role (permission *manage registry*). The EC and holders of
*audit documents* can read both registers.

- **Incoming letters** (Records → Incoming letters → Log a letter): sender, signed by, their reference, date on the
  letter, subject, a short registry summary, enclosures, urgency, confidential, date/time and how it came (hand, post,
  courier, email), and the scanned letter. Registry can attach the scanner's PDF, or photograph each page with a
  phone ("Add a page from the camera"); photos are straightened, reduced and put together into one PDF. The first
  recipient (the EC by default) and any copies are chosen, and the letter gets a registry number
  `KTIRS/REG/IN/2026/0001`. From there it is minuted and forwarded like any other document.
- **Acknowledgment slip**: an A5 PDF with the registry number, offered straight after logging (and on the letter
  page) to hand to the person who delivered it.
- **Incoming register**: filters (open, closed, overdue, how it came, directorate, dates, text) and CSV export.
  Subjects of confidential letters are hidden from Registry; the envelope goes to the addressee.
- **Outgoing letters** (New document → Outgoing letter, or *Reply by letter* on an incoming letter, which fills in
  the addressee and their reference): drafted by staff, sent to the Director, ED or EC to sign. The PDF is a formal
  letter on the framed letter paper with the office's band (Our Ref, Your Ref, addressee, salutation, subject,
  signature and stamp, QR verification) with no internal minute trail.
- **Send for dispatch**: once signed, the holder sends it to Registry with an instruction. The signed PDF is copied to
  the dispatch record and Registry is notified.
- **Dispatch register** (Records → Dispatch): each letter gets a dispatch number `KTIRS/REG/DSP/2026/0001`. Registry
  records how it went (hand, post, courier with waybill, or email) and uploads proof; for email it can send the
  signed PDF from the e-Office itself (queued, reply-to the Service's address). Then it confirms delivery (with the
  acknowledged copy or receipt, not needed for e-Office email) or records it as returned undelivered, which tells the
  officer who asked. Letters typed and signed on paper can be entered with their signed copy. CSV export.
- **Dashboard**: Registry sees letters logged today, overdue incoming letters, letters waiting for dispatch and
  dispatched letters not yet confirmed delivered.

### Upgrading an existing install to Phase 5

```bash
php artisan migrate
```

## What Phase 6 contains

Each file is the digital jacket of a file: number, title, kind (personal, policy, subject, taxpayer, administrative,
legal, project, other), classification, owning directorate/department, custodian, where the paper jacket is kept, and
tags. Registry (permission *manage files*, held by the Registry role) opens files and keeps the register.

- **File numbers**: new files are numbered from *File number format* in Admin → Settings (default
  `KTIRS/{DIR}/{CAT}/{SEQ}`, e.g. `KTIRS/DIRA/POL/0001`; `EC` for the Chairman's office). An existing paper file is
  entered with the number already on its jacket.
- **Who can read a file**: always its custodian, whoever has it now, the EC, and the Director and supervising ED of the
  owning directorate. *Open*: all staff. *Restricted*: staff of the owning directorate (EDs for the Chairman's
  office), Registry and document auditors; others see that it exists and can ask for it. *Confidential*: no one else
  (staff personal files also HR, and holders of *audit confidential documents*); its title is not listed to others.
- **Filing documents**: on any sent document, people in its trail (and Registry) use **File it** and pick a file they
  may add to; or choose a file in **Close and file**. The document becomes the file's next folio and the minute trail
  records it. Anyone who may read the file may read what is filed in it. Confidential documents go only into
  confidential files. Moving a document to another file is for Registry or the file's custodian.
- **Older papers**: the custodian, Registry or whoever holds the file uploads papers (PDF, or phone photos put
  together into one PDF) with their reference, date and tags; each becomes the next folio. Registry can take a folio out
  with a reason; it stays listed as removed and folio numbers are never reused.
- **Search**: the register searches file numbers, titles, descriptions and tags, and lists papers and filed documents
  whose title, reference or tags match, in files the person may read.
- **Requests and movement card**: anyone who can see a file asks for it with a reason and a return date (up to 90
  days). The custodian (or Registry) approves, which issues it to them, or declines with a reason. The custodian can
  also issue a file directly. The holder hands it back, or the custodian records it as received back. Every step is on
  the file's movement card. Holders of overdue files are reminded each weekday; the custodian on the first day and
  then weekly.
- **File index PDF**: the list of folios on the letterhead, for printing and keeping on the paper jacket.
- **Dashboard and menu**: files with you (and their return dates), requests for you to decide, and for Registry the
  files overdue for return; the Files menu shows the number of requests waiting.

### Upgrading an existing install to Phase 6

```bash
php artisan migrate
php artisan db:seed --class=RolesAndPermissionsSeeder   # adds the "manage files" permission to the Registry role
```

## P.A. offices and the filing rule (added after Phase 6)

**Offices and their P.A.s.** The Executive Chairman and each Executive Director have an office with one or more P.A.s.
An ED's office covers the directorates that ED supervises. The EC's office covers the Chairman's own business and any
directorate with no ED. Directors have no P.A.

- **Setting it up:** in *Admin → Users*, open the P.A.'s login and choose **P.A. to** (the EC or an ED). If the P.A.
  should also act on the principal's inbox, add a delegation as before.
- **Letters belong to an office.** A logged letter belongs to the office of the person it is addressed to. An outgoing
  letter belongs to the office of whoever signed it, so a Director's letters go through their ED's office.
- **Central Registry still runs the front desk** and sees every letter. By default it sends the Chairman's letters to
  the EC's P.A. Each P.A. logs letters for their own office, sees that office's part of the incoming and dispatch
  registers, gets told when a signed letter is waiting for dispatch, and records the dispatch.
- **Files:** a P.A. opens files for their office's directorates, keeps them as custodian, and can read, edit, issue
  and receive the office's open and restricted files. Confidential files stay with their custodian.

**Every document goes into a file.**

- A memo, internal letter, report, payment voucher, store requisition or outgoing letter cannot be sent until its
  file is chosen on the form. It goes into the file as soon as it is sent, and the file number is printed on the
  PDF: as "File" in the heading of internal documents, and as "File No" under "Our Ref" on outgoing letters.
- A confidential document goes only into a confidential file. It may be sent before its file is chosen.
- Leave applications and HR requests go into the applicant's personal file automatically, if one is open.
- A logged letter can be filed when it is logged, or later by the office.
- Nothing is closed until it is in a file. Each office's P.A. and Registry can see its **Not yet filed** letters
  on the dashboard and in the incoming register.
- During rollout, *Admin → Settings → Every document goes into a file* can be set to **Optional** while the
  files are being opened.

Demo P.A.s: DEMO-0032 (EC), DEMO-0033 (ED Operations, DIRA and DIRB), DEMO-0034 (ED Corporate Services, DIRC and DIRD).

### Upgrading an existing install

```bash
php artisan migrate     # adds "P.A. to" on users and the office of each letter and dispatch
```

Then, in *Admin → Users*, set **P.A. to** on each P.A.'s login. Existing letters are assigned to the office of their
directorate's ED, or to the EC's office. The filing rule is on from the start. If the files are not ready yet, set it
to **Optional** in Settings.

## What Phase 7 contains

**Circulars** (sidebar → *Circulars*)

- Issued by the EC, the EDs, Directors and HR. A P.A. can draft one for their principal, who publishes it.
- **Audience:** all staff, chosen directorates (their EDs are included), or chosen people. A Director can address
  only their own directorate or chosen people.
- Publishing takes the issuer's PIN. It gives the circular a reference (`KTIRS/{DIR|EC}/CIR/{year}/{no}`), a signed
  PDF with a QR verification code, and files it in the chosen file. Everyone it is sent to is notified.
- A circular can **ask for acknowledgment**. The issuer sees who has read and acknowledged it, by unit, with a list
  of who has not; can send them a reminder (once a day per person), and can export the list to Excel (CSV).
- The issuer or the EC can **withdraw** a circular, with a reason. It stays on record, marked withdrawn.
- The sidebar shows how many circulars are waiting for you; the dashboard lists the latest ones.

**Reports** (sidebar → *Reports*): documents by directorate and status, turnaround time per directorate and per
officer, overdue items, and correspondence volumes. Each can be
filtered by period, directorate and kind, and exported to Excel (CSV) or PDF; exports are recorded in the audit log.
The EC and auditors see the whole Service; an ED or Director sees the directorates they lead; a P.A. sees their
office. Times are in working days (weekends and public holidays not counted).

**Audit log** (*Admin → Audit log*, for administrators with audit rights, auditors and the EC): sign-ins, every
opening of a confidential document (noting whether the reader was in its trail), every action, download and admin
change. Filter by category, event, person, IP address, text and date; export to Excel (CSV) or PDF (the latest
2,000 entries). Every export is itself recorded.

Demo circulars: an all-staff circular from the EC that asks for acknowledgment, one from the Director of Field Operations
(DEMO-0010) to that department, and a draft by HR.

### Upgrading an existing install to Phase 7

```bash
php artisan migrate     # adds circulars and who has read them
```

## What Phase 8 contains

**Stores** (sidebar → *Stores*; for storekeepers, auditors, the EC and the Directors who approve for a store)

- **Stores and catalogue.** Each store has a code, a location, a keeper and a directorate. The catalogue holds every
  item with its code, category, unit and reorder level. Stock is kept per store, at a weighted average cost, and can
  never go below zero. Items can be imported from Excel (CSV) with their opening balances (*Items → Import from Excel (CSV)*).
- **Receipts** (Store Receipt Voucher, SRV): supplier, their reference, the order, who inspected, quantities and unit
  costs, with the delivery note or invoice attached.
- **Issues against approved store requisitions.** When a store requisition is finally approved, the storekeeper is
  notified. They issue what is in stock (all at once or in parts) on a Store Issue Voucher (SIV); the issue is
  minuted on the requisition, and the requester is asked to confirm they received the items. A requisition shows
  what has been issued and what remains, and the keeper can close it when nothing more will be issued.
- **Returns** (SRN), **transfers** between stores (STV), and **adjustments and write-offs** (damaged, expired, lost,
  found, correction). Adjustments, and stock counts that find a difference, wait for approval by the Director of the
  store's directorate (or the EC). Whoever recorded a voucher cannot approve it.
- **Stock counts:** a count sheet for a store; differences become an adjustment awaiting approval.
- **Bin card** for each item in each store: every movement with its running balance.
- **Reports:** stock position and value, items at or below their reorder level, consumption by directorate,
  receipts by supplier, count differences, and requisitions with what remains to issue. Each can be filtered and
  exported to Excel (CSV) or PDF; exports are recorded in the audit log.
- Every voucher has a reference (`KTIRS/STR/{SRV|SIV|SRN|ADJ|STV|STC|OPN}/{year}/{no}`) and a PDF.
- Notifications for requisitions to issue, adjustments to approve, and items that fall to their reorder level.
- When composing a store requisition, the officer picks the store and can fill each line from the catalogue,
  seeing what is in stock.
- **Roles:** the new *Storekeeper* role manages the stores. Auditors can view them.

Demo data: a Main Store (keeper DEMO-0035, Administration & General Services) and a Plates Store (Road Taxes), 14
items with opening balances and receipts, one requisition issued in part and confirmed, one waiting to be issued,
and a write-off waiting for the Director of Administration & General Services (DEMO-0016).

**Also changed:** the correspondence-volumes report now counts circulars, and the ICT admin login is no longer
counted as staff when a circular goes to all staff.

### Upgrading an existing install to Phase 8

```bash
php artisan migrate                                      # stores, items, stock, vouchers and movements
php artisan db:seed --class=RolesAndPermissionsSeeder    # the Storekeeper role and the stores permissions
```

Then give the Storekeeper role to the store officers (*Admin → Users*), set up the stores (*Stores → Stores* tab),
and import the catalogue with opening balances (*Stores → Items → Import from Excel (CSV)*).

## The KTIRS structure (added before Phase 9)

The placeholder Directorates A–D are replaced by the real structure:

| Level | Led by | Examples |
|---|---|---|
| **Directorate** | Executive Director | Revenue Operations (ROD), Corporate Service (CSD), Standard & Compliance (SCD), Digital & Statistics (DSD) |
| **Department** | Director | Personal Income Tax (PITD), Non-Tax Revenue (NTRD), Road Taxes (RTD), Field Operations (FOD), Human Capital Management (HCMD), Administration & General Services (AGSD), Finance & Accounts (FAD), Tax Audit & Compliance (TACD), Taxpayer Service (TSD), Legal Services (LSD), ICT & Database Management (ICTD), Planning, Research & Statistics (PRSD), Revenue Accounting (RAD) |
| **Units of the Executive Chairman's office** | Head, reporting to the EC | Internal Audit (IAU), Public Relations (PRU), Protocol (PTU), Security (SEU) |
| **Area Revenue Office** | Area Revenue Controller | 18 offices under Field Operations (Daura, Funtua, Malumfashi …), each with an address |
| **Desk** | Desk head (optional) | Front desk, Assessment, Collections, Enforcement and Road Taxes in each Area Revenue Office |

- **Memos go up the real chain:** officer → desk head → Area Revenue Controller → Director Field Operations → ED
  Revenue Operations → Executive Chairman. A vacant post is skipped. Directors of the EC's units report to the EC.
- **Each department keeps its own register and reference numbers**, e.g. `KTIRS/PITD/MEMO/2026/0001`. A Controller
  reads the register of their whole office, desks included. An ED reads those of all their departments.
- **Organisation chart** (sidebar → *Organisation*, for all staff): who leads each Directorate, Department, unit
  and Area Revenue Office.
- **Admin** (*Admin → Directorates / Departments / Units & Area Offices*): set each Directorate's ED, which
  Directorate a department belongs to (or none, for the EC's units), and units, Area Revenue Offices and desks.
  Changing a Directorate's ED moves all its departments to the new ED.
- **Import structure** (*Admin → Import structure*): download the current structure as CSV, change it in Excel and
  upload it again. Rows are matched by code; nothing is deleted; if any row has a problem nothing is imported.
- Throughout the screens, "Department" now means a Director's department and "Unit" the units below it.
  (In the code and database the old names stay: the `directorates` table holds Departments, `departments` holds
  units, Area Revenue Offices and desks, and `executive_directorates` holds Directorates.)

Still to confirm with KTIRS: Area Revenue Offices 1–3 (only 18 of the 21 were listed; add them in Admin or by
import), and whether the units listed for the EC's office are right.

### Upgrading an existing install

```bash
php artisan migrate                                  # Directorates, nested units, office addresses
php artisan db:seed --class=OrganisationSeeder       # adds the KTIRS structure (only what is missing)
```

Then set each Directorate's ED (*Admin → Directorates*), and move staff from the old placeholder directorates to the
real departments (*Human Resources → staff record → Post / redeploy*) before marking the placeholders inactive.

## What Phase 9a contains

**Revenue** (sidebar → *Revenue*; for each office's staff, their Controller and Director, the EDs over them,
Revenue Accounting, revenue auditors and the EC). No money is handled here: offices report what they collected
and banked, and headquarters checks it against target. The TMS is not connected yet.

- **Offices that send returns:** all 18 Area Revenue Offices, and the revenue departments at headquarters that
  collect directly (Personal Income Tax, Non-Tax Revenue, Road Taxes). Revenue Accounting keeps the list and the
  **tax heads** (PAYE, Direct Assessment, Withholding Tax, Capital Gains Tax, Stamp Duties, Development Levy,
  Business Premises Levy, Road Taxes, other non-tax revenue) in *Revenue → Tax heads and offices*.
- **Monthly collection return** (`KTIRS/REV/{office}/{YYYY-MM}`): for each tax head, the amount collected, the
  amount paid into the bank, the number of receipts and a note, with remarks and the bank statements or pay-in
  slips attached. Any officer of the office (desks included) can prepare it; the screen shows the target beside
  each line, the running totals and anything not yet banked.
- **The return's journey:** the **Area Revenue Controller** submits it (or the Director, when the Controller's post
  is vacant, and for headquarters departments) → the **Director of Field Operations verifies** it → **Revenue
  Accounting accepts** it, or queries it back to the office with what to correct. Each step is recorded on the
  return and in the audit log, and the next person is notified. Nobody verifies or accepts a return they
  submitted. Revenue Accounting can reopen an accepted return, with a reason.
- **Due date and late returns:** a month's return is due by the 10th of the following month (*Admin → Settings →
  Revenue*). The returns board flags offices that are late, and from the due date the Controller (or Director)
  of each office that has not sent it is reminded every working morning.
- **Targets** for each office, tax head and month (*Revenue → Targets*): set them on a grid (with a helper that
  spreads an annual amount over the twelve months) or import them for every office from Excel (CSV): monthly
  amounts, or an annual amount spread evenly. The template lists every office and tax head with this year's
  targets. If any row has a problem, nothing is imported and every problem is listed.
- **Reports** (Excel (CSV) or PDF; exports are recorded): performance against target by office, ranked; collections
  by tax head with each head's share; the monthly trend with the running total; and the status of every office's
  return for a month, with late returns. Collections count accepted returns only, or optionally every return
  received.
- **Dashboard:** last month's returns received and late, returns waiting for you, and the year to date against
  target, over the offices you see. The sidebar shows how many returns are waiting for you.
- **Roles:** the new *Revenue Accounting officer* role keeps targets, tax heads and offices and accepts returns.
  Auditors can view all revenue. Staff see their own office; Directors and EDs see the offices under them.

Demo data: targets for this year for every office, and returns from January to last month. The month before last
has two late returns and one office that never sent; last month is mixed: Funtua's was prepared by DEMO-0041 and
submitted by DEMO-0040 and is waiting for the Director of Field Operations (DEMO-0010) to verify; others are waiting
for the Revenue Accountant (DEMO-0036), queried, accepted or not started. All figures are fictitious.

### Upgrading an existing install to Phase 9a

```bash
php artisan migrate                                      # tax heads, offices, targets, returns
php artisan db:seed --class=RolesAndPermissionsSeeder    # the Revenue Accounting role and the revenue permissions
php artisan db:seed --class=RevenueSeeder                # tax heads, and an office for every Area Revenue Office (only what is missing)
```

Then give the Revenue Accounting officer role to the Revenue Accounting staff (*Admin → Users*), check the tax heads
and offices (*Revenue → Tax heads and offices*), and import this year's targets (*Revenue → Targets → Import*).

## What Phase 9b contains

**Finance & Accounts** (sidebar → *Finance*; for Accounts officers, Directors and EDs over their departments,
auditors and the EC). No money moves in the e-Office: Finance pays through the bank or the treasury system as
before, and records here what was paid.

- **The budget** (*Finance → Budget*): lines by economic code, each personnel, overhead or capital, for one
  department or agency-wide. For each year a line has its **appropriation**, then **supplementary budgets**,
  **reductions** and **virements** (moving budget from one line to another), each with the approval reference.
  The screens show, for every line, the revised budget, what approved vouchers have **committed** and not yet been
  paid, what has been **paid**, and what is **available**. A reduction or virement can never take away more than
  is left, and the appropriation can never be set below what is already paid and committed.
- **Import from Excel (CSV):** `code, name, category, department_code, year, amount`. The template is the current
  budget, ready to change and import again. Every row is checked first; if any has a problem, nothing is imported.
- **Payment vouchers charged to the budget:** when budget lines exist, a payment voucher must name the line it is
  charged to (its department's or an agency-wide one); the form shows what is left on each. Approvers see the
  budget check on the voucher, in red when it is more than is left. *Admin → Settings → Finance* chooses whether
  that only **warns** (the default) or **blocks** the final approval until a supplementary budget or virement.
- **Finance is told to pay:** at final approval the voucher waits for payment and the Accounts officers are
  notified. *Finance → Payments* lists approved vouchers waiting for payment, oldest first, with the days waiting.
- **Recording a payment** (`KTIRS/FIN/PAY/{YEAR}/{SEQ}`): date, method (bank transfer, treasury e-payment, cheque,
  cash), transaction or cheque reference, the KTIRS account paid from, the gross amount, **withholding tax, VAT,
  stamp duty** and other deductions, the net paid (worked out as you type), a note and the payment advice or
  transfer slip attached. A voucher can be paid in parts. Each payment is minuted on the voucher, logged, and
  the voucher's writer and approver are told. Whoever raised a voucher cannot record its payment.
- **Corrections:** a payment recorded in error is **reversed** with a reason (never deleted) and the voucher waits
  for payment again. A voucher that will not be paid in full can be **closed for payment**, which ends what it
  commits on the budget. A printable payment record (PDF) goes on the voucher file.
- **Reports** (Excel (CSV) or PDF; exports are recorded): budget performance by line; spending by department and by
  category; the payments register; vouchers waiting for payment; deductions to remit by month and by payment;
  monthly spending against the revised budget.
- **Dashboard:** vouchers waiting for payment and what is still to pay on them, paid this month, and the budget used
  this year, over the departments you see. The sidebar shows Finance how many vouchers are waiting.
- **Roles:** the new *Accounts officer* role keeps the budget and records payments. Auditors can view all finance.
  Directors and EDs see their departments' budget and payments; the EC sees everything.

Demo data: 13 budget lines for this year (and last year's appropriation), a supplementary budget and a virement;
six approved vouchers: two paid in full (one with withholding tax), one half paid with WHT, VAT and stamp duty,
one paid and then reversed, and two waiting for the Accounts officer (DEMO-0037). The voucher already with the
Director of Field Operations is charged to Field Operations' printing line. All codes, amounts and payees are
fictitious.

### Upgrading an existing install to Phase 9b

```bash
php artisan migrate                                      # budget lines, appropriations, adjustments, payments; budget line and payment status on vouchers
php artisan db:seed --class=RolesAndPermissionsSeeder    # the Accounts officer role and the finance permissions
```

Then give the Accounts officer role to the Finance & Accounts staff (*Admin → Users*), import this year's budget
(*Finance → Budget → Import from Excel*), and choose warn or block for over-budget vouchers (*Admin → Settings →
Finance*). Vouchers approved before the upgrade are not in the payments queue; vouchers sent after the budget is
imported must name a budget line.

## What Phase 9c contains

**Tax Audit & Compliance** (sidebar → *Tax audit*). Taxpayers are typed in for now; they will come from the TMS
later. No money is received here: payments are made to the KTIRS account as usual and recorded as seen.

- **Audit plans** (*Tax audit → Audit plans*): each year the auditors list the taxpayers to audit and why, and send
  the plan to the Director of Tax Audit & Compliance, who approves it or returns it with a note. No audit notice can
  go out under a plan until it is approved. The Director can also open an audit outside the plan (a petition,
  intelligence), with the reason recorded.
- **Audit cases** (`KTIRS/TACD/AUD/{YEAR}/{SEQ}`): the taxpayer (name, TIN, type, address, tax office), the taxes and
  period, desk or field audit, and the team (a lead and members, chosen by the Director). Each case moves through
  *planned → notice issued → audit under way → findings issued → accepted / objected → paying by instalments /
  with Legal → closed*. Along the way the team records the **records requested** from the taxpayer with dates (and
  when they came in), the **findings** for each tax and period (tax due, tax paid, penalty, interest, worked out to
  the additional tax), the taxpayer's **response** (accepted, or objected with the grounds, after which revised
  findings can be issued), **payments** seen against the assessment, visits, meetings and notes with working papers
  attached. Every step is on the case record, logged, and dates cannot be in the future.
- **Response period:** the taxpayer has 21 days from the findings to pay or object (*Admin → Settings → Tax audit*).
- **The Director decides:** payment by instalments, referral to Legal Services (whose Director is told and can then
  see that case, and only that case), and closing a case as *settled* (only when fully paid), *nil* (nothing more
  due) or *withdrawn* (with the reason). A closed case can be reopened with a reason.
- **Letters (PDF):** the audit notice with the records to make available, the findings letter with the table of
  findings and the date to pay or object, the demand notice for enforcement, and reminder letters to employers.
  They are signed for the Executive Chairman by the Director. **The wording is a template: Legal Services should
  review it before the letters are used.**
- **Compliance visits and enforcement** (`KTIRS/TACD/ENF/{YEAR}/{SEQ}`): what was found (not registered, not filing,
  underpaying, deducting but not remitting), then the steps taken: advice, reminders, demand notices with the amount,
  sealing, distraint, payments seen, follow-ups with a next date. A case ends as *complied* or *closed*, or goes to
  Legal Services.
- **Employers' annual returns** (*Tax audit → Employers' returns*): the list of employers for each year, due by
  31 January of the next; record each return as it comes in (date, staff, emoluments, PAYE deducted), see which are
  on time, late or outstanding, print reminder letters to the outstanding ones (recorded on each), start a year
  from last year's list, or import it from Excel (CSV: `employer_name, tin, address, office_code, received_on,
  staff_count, total_emoluments, paye_deducted`).
- **Reports** (Excel (CSV) or PDF; exports are recorded): audit cases by stage; additional tax assessed and
  collected by tax, by office and by case; ageing of open audits and unpaid assessments; defaulters (employers'
  returns outstanding, assessments unpaid, demand notices unpaid); compliance visits and enforcement; auditors'
  workload.
- **Reminders** (weekdays, 07:55): each audit lead is told of findings whose response date has passed and records not
  produced by their date; each enforcement officer of follow-ups due. One notice per person.
- **Dashboard:** open audits (and responses overdue), additional tax assessed this year and collected on it, and
  enforcement follow-ups due. The sidebar shows each person how many of theirs are due.
- **Who sees what:** the new *Tax auditor* and *Tax audit manager* roles; the Director of Tax Audit & Compliance is a
  manager. Auditors see all cases but work only on those whose team they are on; a staff member put on a team sees
  that case only. The EC and the ED over Tax Audit & Compliance see everything. Internal auditors do **not** get
  access, because taxpayers' affairs are confidential.

Demo data: this year's plan (approved) with cases at every stage: one settled and closed, one whose response is
overdue, one objected, one paying by instalments, one with findings being drafted, one with Legal, one closed nil,
one not started; an audit opened outside the plan with records overdue; next year's plan in draft; four enforcement
cases (a follow-up due, a demand part paid, one complied, one with Legal); and last year's employers' returns (on
time, late and outstanding). The Director is DEMO-0038, the auditor DEMO-0039, the Director of Legal Services
DEMO-0042. All taxpayers, TINs and amounts are fictitious.

### Upgrading an existing install to Phase 9c

```bash
php artisan migrate                                      # audit plans and cases, findings, payments seen, enforcement, employers' returns
php artisan db:seed --class=RolesAndPermissionsSeeder    # the Tax auditor and Tax audit manager roles and permissions
```

Then make sure the Directors of Tax Audit & Compliance (`TACD`) and Legal Services (`LSD`) are set as the heads of
their departments (*Admin → Departments*), give the Tax auditor role to the audit staff (*Admin → Users*), and the
Tax audit manager role to anyone besides the Director who approves plans and closes cases. If the departments use
other codes, set `EOFFICE_TAX_AUDIT_DEPARTMENT` and `EOFFICE_LEGAL_DEPARTMENT` in `.env`.

## What Phase 9d contains

**Road Taxes** (sidebar → *Road taxes*). No money is received here: fees are paid at the bank or on the licensing
platform, and the receipt or payment reference is recorded. What the platform issues can be imported from its
export (CSV).

- **Vehicle register** (*Road taxes → Vehicles*): plate number, type, make, model, colour, year, chassis and engine
  numbers, the owner (name, phone, address, TIN), the office and the date registered. Search by plate, owner, phone
  or chassis, and filter by vehicle licence valid, expiring in 30 days, expired or none. A vehicle can be marked
  transferred out of the State or scrapped.
- **New registration:** a plate is taken from the office's stock (a manager may also use plates at headquarters),
  or a plate issued elsewhere is typed in; the registration fee is recorded with its receipt, and the first vehicle
  licence with it if asked (`KTIRS/RTD/REG/{YEAR}/{SEQ}`, `…/VL/…`). A vehicle registered before can be added to
  the register without a fee.
- **Papers and permits** on the vehicle's page: vehicle licence renewals, roadworthiness, hackney permits, change of
  ownership (the register's owner changes and the previous owner is kept on the paper), proof of ownership. Drivers'
  licences and learners' permits are recorded for a person (*Papers issued → Driver's licence or learner's permit*).
  The fee and the expiry come from the **fee schedule** unless entered (*Road taxes → Fees*: an amount for each
  paper and each offence's fine, for a kind of vehicle or any, and how many months a paper runs). A paper recorded in
  error is cancelled with the reason (by the officer on the same day, by a manager after), never deleted.
- **Lists** (*Road taxes → Lists*): the kinds of paper and permit, the offences and the kinds of vehicle are kept by
  the Road Taxes managers. They add an entry (a paper: its short code in the paper number, whether it is issued to a
  person and whether it runs out, and its fee; an offence: its fine; a kind of vehicle: the plate it normally takes),
  rename it and switch it off. A switched-off entry is no longer offered on forms, while the records using it keep
  it. The entries the e-Office started with can be renamed and switched off but not removed, and registration stays
  on; an entry added there can be removed until it is used. Papers that run out appear on the vehicle's page, the
  expiring papers report and the import.
- **Number plate stock** (*Road taxes → Plates*): the manager records each delivery from the Store as a run of
  numbers (e.g. KTN 001 AA to KTN 300 AA, by category), sends plates to offices (the lowest numbers first), and finds
  any plate to see where it is and which vehicle has it. Plates damaged or lost are recorded with a note. An office
  is low when it has fewer plates of a category than the setting (*Admin → Settings → Road taxes*, default 20).
- **Collections and banking** (*Road taxes → Collections & banking*): for each office and day, the fees for papers
  issued plus fines paid, against what was banked for that day (lodgements recorded with bank and teller
  reference, or imported from the bank statement or settlement report as CSV: `office_code, collection_date,
  banked_on, bank, reference, amount, agent_code`). A day that does not match after the banking days allowed
  (default 2) is flagged until the Area Revenue Controller, a Director over the office or the manager explains it.
- **Offences and fines** (`KTIRS/RTD/OFF/{YEAR}/{SEQ}`, or the booklet's number): offence, place, plate (matched to
  the register), driver or owner, fine (from the schedule unless entered), vehicle held. The fine is recorded as
  paid with its receipt, waived by a manager, or charged to the mobile court by a manager or a head over the office;
  a held vehicle is released only after the fine is paid or waived.
- **Agents and commission** (*Road taxes → Agents*): agents with their office and commission rate; papers can be
  recorded against an agent. Each month the manager works out the commission on the agents' papers and approves it;
  Finance & Accounts is told and records the payment (*Finance → Agents' commission* for those without Road Taxes
  access).
- **Import from the licensing platform** (*Papers issued → Import from the platform*, CSV: `number, kind,
  plate_number, holder_name, holder_phone, issued_on, expires_on, amount, receipt_reference, office_code,
  agent_code, vehicle_type, make, model`): all rows are checked first and nothing is imported if any has a problem;
  vehicles not on the register are added from the row.
- **Reports** (Excel (CSV) or PDF; exports are recorded): collections by office, by kind of paper and by day;
  banking reconciliation with the days that do not match; plate stock and plates issued; papers expiring in a period
  (and already expired) with the owner's phone; offences and fines, and vehicles held; agents' collections and
  commission.
- **Reminders** (weekdays, 08:05): each office's road tax officers and its heads are told of banking differences
  not explained; the managers of offices low on plates. One notice per person.
- **Dashboard:** collected this month, banking differences not explained, plates in stock, vehicle licences
  expiring in 30 days, fines unpaid. The sidebar counts vehicles still held.
- **Who sees what:** the new *Road tax officer* and *Road taxes manager* roles; the Director of Road Taxes is a
  manager. An officer works at the offices they belong to (headquarters, or the road taxes desk of an Area Revenue
  Office). The Area Revenue Controller and the Directors and ED over an office see that office. The EC, the ED over
  Road Taxes, internal auditors and Revenue Accounting see all offices.

Demo data: a sample fee schedule, three deliveries of plates sent to the Road Taxes office at headquarters and to
Funtua (one damaged), twenty vehicles registered over the last months with their first licence, eight older vehicles
with licences valid, expiring and expired, renewals, a change of ownership, drivers' licences, a cancelled paper, five
offences (paid, unpaid with the bus held, waived, sent to court), lodgements for every day with one difference
explained and one not, three agents, last month's commission approved and this month's in draft. The Director is
DEMO-0043, the officers DEMO-0044 (headquarters) and DEMO-0045 (Funtua). All owners, plates, amounts and references
are fictitious, and so is the fee schedule: enter the approved one.

### Upgrading an existing install to Phase 9d

```bash
php artisan migrate                                      # vehicles, papers, plates, offences, lodgements, agents, commission, fee schedule
php artisan db:seed --class=RolesAndPermissionsSeeder    # the Road tax officer and Road taxes manager roles and permissions
```

Then make sure the Director of Road Taxes (`RTD`) is set as the head of the department (*Admin → Departments*),
give the Road tax officer role to the staff at headquarters and on each Area Revenue Office's road taxes desk
(*Admin → Users*), enter the fee schedule (*Road taxes → Fees*), and record the plates in stock (*Road taxes →
Plates*). Vehicles already licensed can be added from the platform's export (*Papers issued → Import*). If the
department uses another code, set `EOFFICE_ROAD_TAXES_DEPARTMENT` in `.env`.

## What Phase 9e contains

**Revenue Administration** (sidebar → *Tax administration*, and *Revenue → Receipts* and *Bank reconciliation*).
No money is received here: taxes are paid at the collecting banks or on the State's payment platform, and what
they report is imported. Taxpayers are typed in for now (the TMS is not connected).

- **Taxpayers** (*Tax administration → Taxpayers*): TIN, name, type (individual, business, employer), RC or BN
  number, phone, email, address and the office that keeps the taxpayer. The taxpayer's page shows their
  assessments, receipts, TCC applications, objections and refunds.
- **Assessments** (`KTIRS/PITD/ASM/{YEAR}/{SEQ}`): self-assessment, best of judgement, government, additional or
  levy, for a tax head and year (or period), with income assessed, tax payable and the basis. The officer drafts;
  the manager or a head over the office issues, which prints the **notice of assessment** (PDF) with the due date
  (default 30 days). Receipts are linked to the assessment to show what is paid and the balance; an assessment
  past its due date with a balance is overdue. The manager can withdraw one issued in error.
- **Objections** (`…/OBJ/…`): received against an issued assessment (flagged late after the objection period,
  default 30 days), reviewed and decided by the manager: upheld (the assessment is withdrawn), partly upheld (a
  revised assessment replaces it, and its receipts move to it), refused, withdrawn by the taxpayer, or appealed to
  the Tax Appeal Tribunal.
- **Receipts** (*Revenue → Receipts*): imported from the payment platform's export (CSV: `receipt_number, paid_on,
  payer_name, tin, tax_head, office_code, mda, bank, payment_reference, amount, assessment_number`). All rows are
  checked first and nothing is imported if any has a problem; receipts already imported are skipped. A receipt is
  linked to its taxpayer by TIN and to its assessment by number when given.
- **Bank reconciliation** (*Revenue → Bank reconciliation*, for Revenue Accounting and those who see every office):
  statements from the collecting banks are imported (CSV: `value_date, reference, narration, amount`; only credits
  are kept, and a statement imported twice adds nothing). *Match automatically* pairs a credit with a receipt by bank
  and reference, or by bank, amount and a date within 3 days, only where there is one possible pair. Others are
  matched by hand (one credit to one or more receipts that add up to it), or marked not revenue (e.g. a transfer
  between KTIRS accounts) with a reason. Credits and receipts not matched after the days allowed (default 5) are
  flagged.
- **Tax clearance certificates** (`…/TCA/…`): the certificate is issued on the separate TCC platform; here the
  application is **file work**. It is received at an office with its papers and opens with the officer, who holds
  the file. The last three years' income, tax due and tax paid are filled in from the records (years from before
  the e-Office are typed from the returns file); any change for a reason (income found on a bank statement, a
  receipt not in the records) is recorded as an **adjustment** with its reason, so the figures from the records
  stay and the page shows each year after adjustments and the tax still to pay. The officer ticks the checks
  (identity, three years, returns, tax paid, no arrears, no open audit), queries the taxpayer if needed, and may
  **send the file** with a minute to a colleague, the Area Revenue Controller or a manager; only the person holding
  it works on it, and every move is in the **minutes**. The officer then recommends it to the **Director**, who
  approves it, returns it for more work, or refuses it with the reason (a manager or the Director can also call for
  a file). Once approved, the file is back with the officer, who issues the certificate on the platform and records
  its **number**, date of issue, expiry (31 December if blank) and a scanned copy; the file then closes. The
  e-Office no longer prints or verifies the certificate. An application should be decided within the days allowed
  (default 14).
- **Refunds** (`…/RFD/…`): a claim received at an office, reviewed by the officer who recommends an amount (not more
  than claimed), approved by the manager, or by the Executive Chairman above the threshold (default ₦1,000,000),
  or rejected. Finance & Accounts is told of an approved refund and records the payment (*Finance → Tax refunds to
  pay* for those without Tax administration access).
- **Reports** (Excel (CSV) or PDF; exports are recorded): *Tax administration → Reports*: assessments issued,
  paid and outstanding with ageing; TCCs received, approved, issued and refused, days taken, and the files being processed with who has them; top 50 taxpayers by tax
  paid; objections and refunds. *Revenue → Reports* adds receipts by tax and office (with how much is matched to
  the bank), receipts by MDA, and the bank reconciliation.
- **Reminders** (weekdays, 08:10): whoever holds a TCC file due within two days or overdue; the managers of
  overdue TCC applications (with who holds them) and of objections open beyond the objection
  period; Revenue Accounting of bank credits and receipts not matched; Finance of approved refunds not paid. One
  notice per person.
- **Dashboard:** tax owed and overdue, TCC applications open and overdue, objections open, refunds awaiting a
  decision, and bank credits not matched. The sidebar counts the TCC files with you, objections and refunds to act on.
- **Who sees what:** the new *Tax officer* and *Tax administration manager* roles; the Director of Personal Income
  Tax (`PITD`) is a manager. An officer works at the offices they belong to (headquarters, or the assessment desk of
  an Area Revenue Office). The Area Revenue Controller and the Directors and ED over an office see that office.
  The EC, the ED over the department and Revenue Accounting see all offices. Tax auditors do not see taxpayers
  here yet.
- **Settings** (*Admin → Settings → Tax administration*): days to pay an assessment, days to object, days to decide
  a TCC, the refund amount the EC approves above, and the days allowed to match a bank credit.

Demo data: eight fictitious taxpayers at headquarters and Funtua; assessments issued, objected, revised and one in
draft; an objection partly upheld, one refused, one open; eighteen receipts from the platform and two bank
statements, matched automatically with one credit unknown, one transfer marked not revenue and one receipt not
yet on a statement; TCC application files issued (number recorded from the platform), approved and waiting for
the number, with the Director (with adjustments for rent found on a bank statement), under review and overdue,
refused on the officer's minute, and just received; refunds paid, approved, awaiting the EC and
received. The manager is DEMO-0013, the officers DEMO-0046 (headquarters) and DEMO-0047 (Funtua); Revenue Accounting
is DEMO-0036. All names, TINs, amounts and references are fictitious.

### Upgrading an existing install to Phase 9e

```bash
php artisan migrate                                      # taxpayers, assessments, receipts, bank statements, TCCs, objections, refunds
php artisan db:seed --class=RolesAndPermissionsSeeder    # the Tax officer and Tax administration manager roles and permissions
```

Then make sure the Director of Personal Income Tax (`PITD`) is set as the head of the department (*Admin →
Departments*), give the Tax officer role to the staff at headquarters and on each Area Revenue Office's assessment
desk, and the Tax administration manager role to anyone else who decides (*Admin → Users*), check the settings
(*Admin → Settings → Tax administration*), then add taxpayers and import the platform's receipts and the banks'
statements. If the department uses another code, set `EOFFICE_TAX_ADMIN_DEPARTMENT` in `.env`.

## What Phase 9f contains

**Taxpayer Service** (sidebar → *Taxpayer service*). The desk at headquarters belongs to the Taxpayer Service
department; each Area Revenue Office's front desk records its own work.

- **Service desk** (`KTIRS/TSD/CAS/{YEAR}/{SEQ}`): every enquiry, complaint or request, whether walk-in, phone,
  email, letter, WhatsApp or the website, with who it is from (a TIN links it to the taxpayer on the register),
  what it is about and the details.
  - **Answered at the counter:** tick *Answered at the desk* and it is resolved at once.
  - **Otherwise:** the officer keeps it, or assigns it, or refers it to anyone in the Service who can answer it (a tax
    officer, Revenue Accounting, a Director). That person sees the case under *Cases referred to me* and works on it
    even without the Taxpayer Service role.
  - **The trail:** notes, what the taxpayer was told, waiting for the taxpayer, and assignments.
  - **Closing:** whoever has the case resolves it; the desk confirms with the taxpayer and closes it with their rating
    (1 to 5) and comments. A case is reopened, with a new deadline, if the taxpayer comes back.
  - **Deadlines,** in working days: 5 for enquiries and requests, 3 for complaints, the next working day for urgent
    cases. The managers are told of every complaint when it is received.
  - **Acknowledgment slip** (PDF) with the case number and the date it is due.
- **Taxpayer registration (TMS)** (`…/REG/…`): taxpayers are registered on TMS, a separate platform. The e-Office
  keeps the file: the papers, the checks, the TIN TMS gave, and the letters. A record (individual, business, employer
  or MDA) names the tax office that will keep the taxpayer.
  - **Registered at the desk first:** the officer ticks the papers seen (form, identity, CAC or MDA letter, address,
    photograph) and can query the applicant for what is missing. Once every paper is checked, the taxpayer is
    registered on TMS and the record is marked as being registered. When TMS gives the TIN, it is recorded here.
  - **Already registered on TMS:** tick *Already registered on TMS* on the new record and give the TIN and the date.
    The record is kept as registered at once.
  - Either way, the taxpayer is added to the register and the tax officers at that office are told.
  - **Papers** (the form, ID, CAC papers, the TMS printout) are uploaded with the record or later, and downloads are
    recorded.
  - Possible duplicates already on the register (same phone, registration number or a similar name) are shown, so a
    taxpayer is not registered twice. A record can be closed without registering, with the reason.
  - **PDFs:** an acknowledgment slip, and the **TIN notification** letter.
  - Records not done on TMS after the days allowed (default 3 working days) show as overdue.
- **Outreach** (*Taxpayer service → Outreach*): workshops, radio and TV programmes, market and community visits,
  schools and tax clubs, social media campaigns, with the place or medium, the audience and how many people were
  reached.
- **Reports** (Excel (CSV) or PDF; exports are recorded):
  - **Service desk performance** by category, office and channel: received, resolved, on time, average working days,
    still open, overdue, average rating;
  - **Complaints**, every one with where it stands;
  - **Taxpayer registration** by kind of taxpayer and office: registered on TMS, closed, and average working days to register;
  - **Outreach** by kind, with people reached.
- **Reminders** (weekdays, 08:15): whoever has a case due today or overdue; the managers, of overdue cases and
  complaints; the desk, of registrations not yet done on TMS. One notice per person.
- **Dashboard:** cases open, with you, overdue, complaints open, registrations being processed, taxpayers registered this month.
  A taxpayer's page in Tax administration lists their service desk cases.
- **Who sees what:**
  - **Roles:** the new *Taxpayer service officer* and *Taxpayer service manager*; the Director of Taxpayer Service is a
    manager.
  - **Officers in the department** work at the desk at headquarters and see every office's cases.
  - **Officers at an Area Revenue Office** work at that office, and its Controller and the heads over it see it.
  - **The EC and the ED over the department** see everything.
- **Settings** (*Admin → Settings → Taxpayer service*): working days to resolve a case, to resolve a complaint, and to
  register a taxpayer on TMS.

Demo data: fourteen cases at headquarters and Funtua over the last weeks, covering:
- answered at the desk, and referred to tax officers and Revenue Accounting;
- resolved and rated, an urgent one, a reopened one;
- a complaint overdue with the Director, and one with the Funtua tax officer.

There are also eight registration records (two registered on TMS with their TINs, and one recorded after it was done
on TMS, which added three taxpayers to the register; one being registered and overdue, one queried, one not yet
checked, one closed as already registered, one just received) and six outreach activities.
The Director is DEMO-0048, the officers are DEMO-0049 (headquarters) and DEMO-0050 (Funtua); DEMO-0046 sees the cases
referred to them. All names, TINs and phone numbers are fictitious.

### Upgrading an existing install to Phase 9f

```bash
php artisan migrate                                      # service cases and their trail, registration records, outreach
php artisan db:seed --class=RolesAndPermissionsSeeder    # the Taxpayer service officer and manager roles and permissions
```

Then make sure the Director of Taxpayer Service (`TSD`) is set as the head of the department (*Admin →
Departments*). Give the Taxpayer service officer role to the staff at the desk at headquarters and to each Area
Revenue Office's front desk officer (on the office's Front desk unit, e.g. `FUN-FDK`), and the manager role to anyone
else who supervises (*Admin → Users*). Check the deadlines (*Admin → Settings → Taxpayer service*). If the department
uses another code, set `EOFFICE_TAXPAYER_SERVICE_DEPARTMENT` in `.env`.

## What Phase 9g contains

**ICT & Database Management** (sidebar → *ICT*, for everyone).

- **Help desk** (`KTIRS/ICTD/TKT/{YEAR}/{SEQ}`): any member of staff raises a request (computer or hardware,
  software, network or internet, e-Office account or password, email, printer or scanner, other), says how urgent it
  is, and can pick the equipment concerned (their own, or shared equipment in their department).
  - An ICT officer may log a request for a caller, and keep it themselves.
  - The ICT team is told of every new request. A manager assigns it to a technician; an officer can take one
    nobody has.
  - **The trail:** comments between the technician and the person who asked, and notes for ICT staff only (the
    person who asked does not see those). A request can be put on hold (waiting for a part or a vendor), and its
    priority changed, which moves the deadline.
  - **Deadlines,** in working days from the request: critical (nobody can work) the same working day; high 1;
    normal 3; low 5.
  - **Closing:** the technician resolves it; the person who asked confirms the fix and rates the help (1 to 5), or
    says it is still not fixed, which reopens it with a new deadline. A fix not confirmed in 5 working days closes by
    itself, unrated.
  - **Who sees what:** everyone sees their own requests (*My ICT requests*). Heads of department and of units see
    their department's or unit's; ICT staff, the ED over ICT and auditors see all.
- **Asset register** (`KTIRS/ICTD/AST/{YEAR}/{SEQ}`, or the tag an item already carries): computers, printers,
  scanners, UPS, network devices, servers, phones, projectors and POS terminals.
  - Each item records its make, model and serial number (a duplicate serial number is refused), specification,
    date acquired, cost, supplier, LPO or stores receipt, and warranty.
  - ICT officers issue an item to a member of staff (it goes to their unit unless another is chosen), move it to
    another office or room, take it back to the store, send it for repair and receive it back, or mark it faulty.
    The holder is told when it is issued to them and when it comes back from repair.
  - Only a manager disposes of an item (auction, scrapped, donated, lost or stolen, returned to the supplier), with
    the approval and any proceeds; it stays in the records.
  - Every step is in the item's **history**; its help desk requests are listed with it.
  - **Handover form** (PDF) for the officer to sign when equipment is issued.
  - **My equipment:** everyone sees what is issued to them, with a link to report a fault.
  - Heads of department and of units see their own equipment; ICT staff and auditors see it all.
- **Licences** (*ICT → Licences*): software licences, antivirus, domain names, hosting, internet links and support
  contracts.
  - Each records the vendor, the contract or order number (never the key itself), seats, the current period, the cost
    and the officer responsible.
  - Each renewal (new period, cost, order or receipt) is kept. An entry can be marked as not renewed.
- **Reports** (Excel (CSV) or PDF; exports are recorded):
  - **Help desk performance** by category, priority and department: raised, fixed, on time, average working days,
    still open, overdue, rating;
  - **Technicians**: the same, per member of the ICT team;
  - **Asset register** by kind and status, with cost, by department; items five years old or out of warranty (for the
    replacement budget); items held by staff who have left;
  - **Licences and renewals.**
  - Heads of department see the help desk and asset reports for their department only.
- **Reminders** (weekdays, 08:20):
  - technicians, of their requests due today or overdue;
  - managers, of requests overdue or not yet assigned;
  - managers and the officer responsible, of licences expiring (30, 14, 7 and 1 day before, on the day, and every
    Monday once expired).
  - The same run closes fixes not confirmed in time. One notice per person.
- **Dashboard** (ICT staff, auditors, heads): requests open, not yet assigned, with you, overdue; equipment on the
  register and how many are faulty or in repair; licences to renew.
- **Roles:** the new *ICT officer* and *ICT manager*; the Director of ICT is a manager. Auditors now also read ICT.
- **Settings** (*Admin → Settings → ICT help desk*): working days for high, normal and low priority, days before a
  fix closes by itself, and days before a licence expires to start reminding.

**Front desk in every Area Revenue Office.** Each office now has a *Front desk* unit beside its Assessment,
Collections, Enforcement and Road Taxes desks (e.g. `FUN-FDK`, "Funtua – Front desk"), for the Taxpayer Service front
desk officer.

Demo data:
- **Equipment:** 23 items at headquarters and Funtua, including old desktops out of warranty, a desktop under repair
  with a laptop lent in its place, and one scrapped.
- **Help desk:** 11 requests: fixed and rated (one critical network failure at Funtua, fixed the same day); one
  reopened and now on hold; one closed without confirmation; one resolved and waiting for the person to confirm; two
  in progress (one overdue); two not yet assigned.
- **Licences:** six (one expiring within 30 days, one expired, one renewed, one not renewed).

The Director is DEMO-0051 and the ICT officers are DEMO-0052 and DEMO-0053. All makes, serial numbers, vendors and
amounts are fictitious.

### Upgrading an existing install to Phase 9g

```bash
php artisan migrate                                      # equipment and its history, help desk requests, licences
php artisan db:seed --class=RolesAndPermissionsSeeder    # the ICT officer and manager roles; auditors read ICT
php artisan db:seed --class=OrganisationSeeder           # adds the Front desk unit to every Area Revenue Office
```

Then:
- Make sure the Director of ICT (`ICTD`) is set as the head of the department (*Admin → Departments*).
- Give the ICT officer role to the technicians, and the manager role to anyone else who assigns requests (*Admin →
  Users*).
- Move each area office's front desk officer onto its new Front desk unit (a posting in HR, or *Admin → Users*).
- Load the existing equipment (tags already on items can be kept) and the licences.
- If the department uses another code, set `EOFFICE_ICT_DEPARTMENT` in `.env`.

## What Phase 9h contains

**Transport & Logistics** (sidebar → *Transport*, for everyone). This is the Service's own fleet; road taxes paid by
the public are in Phase 9d.

- **Vehicle requests** (`KTIRS/AGSD/TRP/{YEAR}/{SEQ}`): any member of staff asks for a vehicle: where to, what for,
  leaving and back by, how many passengers and who.
  - **Approval:** by the head of their unit (for a desk, the head of the office above it), else the Director of their
    department, else the ED over it. The form says who before it is sent. Directors and above need no approval.
    Someone acting for the approver (a delegation) can decide, and so can the Director over the unit.
  - A transport officer may log a request for a caller.
  - **Allocation:** a transport officer gives an approved request a vehicle and a driver. Refused:
    - a vehicle or driver already on another trip at that time;
    - a vehicle grounded, in the workshop, or with expired insurance, vehicle licence or roadworthiness;
    - a driver who is not registered, or whose licence has expired.

    The officer is warned (not stopped) when papers or the licence expire during the trip, or when there are more
    passengers than seats. Pool vehicles are listed first; vehicles attached to an office or an officer are marked.
    The vehicle and driver can be changed until it leaves.
  - **Trip authority** (PDF, the movement order the driver carries), with spaces for the odometer readings.
  - **Closing:** once the trip has left, the officer or the driver records the odometer out and in and the time back;
    the vehicle's odometer moves on.
  - The requester can cancel while it is open; so can the transport unit.
  - Everyone is told at each step: the approver, the transport unit, the requester, the driver.
  - **Who sees what:** everyone sees their own; heads of department and units their people's; drivers the trips they
    drive; transport staff, the ED over Administration and auditors all.
- **Fleet register** (`KTIRS/AGSD/FLT/{YEAR}/{SEQ}`, or the fleet number a vehicle already carries).
  - Each vehicle: plate number (no duplicates), kind, make, model, year, colour, chassis and engine numbers, fuel,
    seats, date acquired and cost, odometer.
  - It can be attached to a department or unit (or the pool), be the official vehicle of an officer, and have a regular
    driver.
  - **Papers:** insurance, vehicle licence and roadworthiness, each with its expiry date and renewals; the next
    service by kilometres or date.
  - Transport officers can also ground a vehicle (unsafe, papers missing) and put it back on the road, and correct
    the odometer with a reason.
  - Only a manager disposes of a vehicle (auction, boarded, transferred, written off, stolen), with the approval and
    any proceeds.
  - Every step is in the vehicle's **history**, with its trips, fuel and workshop jobs, and its km per litre over the
    last 12 months.
- **Drivers:** a manager registers members of staff who may drive, with their licence number, class and expiry, and
  can stand them down. The list shows each driver's trips and kilometres this year.
- **Fuel log:** litres, amount, odometer, station, receipt or coupon number and driver. A reading lower than the last
  fill is refused. Only a manager deletes an entry, with a reason.
- **Maintenance** (`KTIRS/AGSD/JOB/{YEAR}/{SEQ}`): services, repairs, tyres, batteries, accidents and body work, with
  the workshop and odometer.
  - A job marked *off the road* puts the vehicle in the workshop until the last such job is closed.
  - Closing records the work done, the cost, the invoice or payment voucher and the next service; a 5,000 km service
    interval is suggested.
- **Reports** (Excel (CSV) or PDF; exports are recorded):
  - **Fleet and papers:** vehicles by kind and status, papers expired, expiring or not recorded, services due,
    drivers' licences to renew;
  - **Trips:** requests by department (asked, approved, completed, not approved, cancelled, km); completed trips by
    vehicle (km, days out) and by driver (km, back late);
  - **Fuel** by vehicle (litres, amount, ₦ per litre, km per litre) and by month;
  - **Maintenance** by kind and by vehicle (cost, days off the road), and jobs still open;
  - **Running cost** per vehicle: fuel and maintenance against kilometres on completed trips, and ₦ per km.
  - Heads of department see the trips report for their own people only.
- **Reminders** (weekdays, 08:25):
  - the transport unit, of approved requests waiting for a vehicle, trips that should be back, papers expiring (30,
    14, 7 and 1 day before, on the day, and every Monday once expired), services due, and drivers' licences to renew;
  - each driver, of their own licence;
  - approvers, of requests waiting more than a working day.
  - One notice per person.
- **Dashboard:** requests to approve (for approvers); for transport staff, requests to allocate, vehicles out now and
  those that should be back, vehicles on the road, papers to renew and services due.
- **Roles:** the new *Transport officer* and *Transport manager*. The Director of Administration & General Services and
  the head of the Transport unit are managers. Auditors now also read Transport.
- **Settings** (*Admin → Settings → Transport*): days before papers or a licence expire to start reminding; days and
  kilometres before a service to start reminding; the usual service interval.

**A Transport unit** (`AGSD-TRN`) under Administration & General Services, which had none.

Demo data:
- **Fleet:** eight vehicles: the Executive Chairman's official car; pick-ups for Field Operations and Funtua; the
  staff bus; two pool cars (one grounded, roadworthiness expired); a motorcycle on Funtua's enforcement desk
  (licence expiring, service due); and an old pick-up sold at auction.
- **Drivers:** three; one licence expires within 30 days.
- **Requests:** 17 over five months: 11 completed; one out and late back; one allocated for tomorrow; one approved
  and waiting for a vehicle; one waiting for approval; one not approved; one cancelled.
- **Fuel and maintenance:** 22 fills and five workshop jobs (one Hilux in the workshop now).

The Director of Administration is DEMO-0016, the Head of Transport DEMO-0054, the transport officer DEMO-0055 and the
drivers DEMO-0056 to DEMO-0058. Plates, chassis numbers, workshops and amounts are fictitious.

### Upgrading an existing install to Phase 9h

```bash
php artisan migrate                                      # vehicles and their history, drivers, requests, fuel, maintenance
php artisan db:seed --class=RolesAndPermissionsSeeder    # the transport officer and manager roles; auditors read Transport
php artisan db:seed --class=OrganisationSeeder           # adds the Transport unit (AGSD-TRN) under Administration
```

Then:
- Make sure the Director of Administration & General Services (`AGSD`) is set as the head of the department, and
  set the head of the new Transport unit (*Admin → Departments*).
- Give the transport officer role to the transport staff (*Admin → Users*).
- Move the transport staff and drivers onto the Transport unit (a posting in HR, or *Admin → Users*).
- Register the drivers, then load the fleet with its papers.
- If transport sits elsewhere, set `EOFFICE_TRANSPORT_DEPARTMENT` and `EOFFICE_TRANSPORT_UNIT` in `.env`.

## What Phase 9i contains

**Legal Services** (sidebar → *Legal*). Every member of staff can ask Legal for advice; the rest is for Legal
Services, with a read-only view for the heads concerned. Legal work is privileged: **internal auditors do not see it**.

- **Matters** (*Legal → Matters*): suits KTIRS brings to recover tax, appeals at the Tax Appeal Tribunal,
  prosecutions, suits against the Service, staff and contract disputes. Each has the parties and their counsel, the
  court and suit number, the department concerned, counsel (a legal officer, and external counsel with the fee
  agreed), the amount claimed and a summary. A matter moves *preparing → in court → judgment → appeal → closed*:
  - **Filing** puts it in court. **The court diary** holds every sitting; counsel records what happened on or after
    the day, and an adjournment sets the next sitting. A date can be moved, with the reason. The matter's *next date*
    is kept from the diary, and matters in court with no next date are listed.
  - **Judgment** (for KTIRS, against it, or partly for it) with any sum awarded; either side may **appeal**, which moves
    the matter to the higher court. **Recoveries** are recorded on matters KTIRS brought, so *claimed, awarded,
    recovered and outstanding* are known.
  - A **manager closes** a matter with its outcome (won, lost, settled, paid, struck out, withdrawn); future sittings
    are taken off the diary. A closed matter can be reopened. Every step is in its history, with court papers attached.
- **Referrals from Tax Audit** (*Legal → Referrals*): audit and enforcement cases the Director of Tax Audit sends to
  Legal wait here until a matter is opened on them (the form is filled from the case). Tax Audit is told of each
  sitting and of the judgment, sees the matter from its case, and goes on recording the payments on the case itself;
  Legal does not record them again (the matter shows what was collected on the case since the referral).
- **Requests for advice** (*Legal → Ask Legal*): any member of staff asks (opinion, contract or document review,
  dispute) with papers attached, normal or urgent. A manager assigns it (an officer may take one nobody has); it is
  due in **10 working days, 2 if urgent**. The person asking and Legal exchange messages; Legal may keep **notes and
  papers for itself** that the person asking does not see. The answer is given in writing with a **signed advice
  (PDF)**, marked privileged. The person asking can send it back with a follow-up question, or withdraw it. The head
  of the department or unit sees the requests from it.
- **Agreements** (*Legal → Agreements*): the register of the Service's contracts, MoUs, bank and collection agreements
  and leases: the other party, the department responsible, value, dates, the signed copy, and the advice it came from.
  Renewals and extensions move the end date (with the history); a **manager records a termination**. Agreements
  ending within **60 days**, and ended ones, are flagged; the head of the department responsible sees its agreements.
- **Reports** (*Legal → Court diary and reports*, CSV and PDF): the **court diary** (sittings in a period, by default
  the next 30 days); **matters** by kind and stage, opened and closed with their outcomes, by counsel, with external
  counsel; **recovery of tax** (claimed, awarded, recovered, and Tax Audit's referrals); **legal advice** (answered,
  on time, days taken, by department: heads see their own); **agreements** (by kind, ending soon or ended, value).
- **Reminders:** `legal:reminders` (weekdays) tells counsel of tomorrow's sittings (on Mondays the week's), sittings
  not yet recorded and matters in court with no date; tells the managers of referrals waiting more than **5 working
  days** and requests not assigned; tells the officer and managers of advice overdue; and tells Legal and the head
  of the department responsible of agreements ending (at 60, 30, 14, 7 and 1 day, on the day, and on Mondays once
  ended).
- **Dashboard:** Legal's panel (in court this week, open matters, sittings not recorded, advice open and not
  assigned, referrals waiting, agreements ending).
- **Roles:** the new *Legal officer* and *Legal manager*, and a *View legal* permission. The Director of Legal Services
  (head of `LSD`) is a manager without a role; the Executive Director over Legal sees everything, read-only.
- **Settings** (*Admin → Settings → Legal*): working days to answer advice (normal and urgent), days before a
  referral is chased, and days of notice before an agreement ends.

**Demo data.** Seven matters: the two cases Tax Audit referred (a recovery suit in court with a sitting this week,
and a pre-action demand being negotiated), an appeal at the Tax Appeal Tribunal decided for KTIRS and taken further by
the taxpayer (no date yet), a former officer's suit with external counsel and a sitting not recorded, a contractor's
claim in court in two days, a prosecution closed with the fine paid, and a settled recovery suit. Six requests for
advice (answered, in progress, one overdue, one not assigned, one withdrawn); six agreements (in force, ending in
25 days, ended, open-ended, renewed, terminated). The Director of Legal Services is DEMO-0042 and the legal officers
are DEMO-0059 and DEMO-0060. Parties, suit numbers and amounts are fictitious.

### Upgrading an existing install to Phase 9i

```bash
php artisan migrate                                      # matters, sittings, advice, agreements and their histories
php artisan db:seed --class=RolesAndPermissionsSeeder    # the legal officer and manager roles, and View legal
```

Then:
- Make sure the Director of Legal Services is set as the head of `LSD` (*Admin → Departments*).
- Give the legal officer role to the legal staff (*Admin → Users*), and the legal manager role to anyone besides the
  Director who assigns work, closes matters or terminates agreements.
- Open matters for cases already in court (Tax Audit's referrals are waiting under *Legal → Referrals*), and register
  the agreements in force with their signed copies.
- If Legal sits elsewhere, set `EOFFICE_LEGAL_DEPARTMENT` in `.env`.

## What Phase 10 contains

- **Two-step sign-in** (`app/Support/TwoFactor.php`): after the password, a 6-digit code from an authenticator app
  (Google Authenticator, Microsoft Authenticator, Authy). Set up under *Profile → Two-step sign-in* with a QR code; 8
  one-time recovery codes are shown once (stored only as hashes); the secret is stored encrypted. A code cannot be used
  twice; 5 wrong codes lock the step for 15 minutes; recovery-code sign-ins are logged and warn the user.
  **Required** on the live server (`APP_ENV=production`, or `EOFFICE_TWO_FACTOR_ENFORCE=true`) for the ranks in
  `EOFFICE_TWO_FACTOR_RANKS` (default: every rank) and every Super Admin: they are taken to the set-up page until
  it is done. Users move to a new phone themselves; a Super Admin can reset it for someone who lost both phone and
  codes (*Admin → Users*), never their own. Every change is in the audit log.
- **Security review**: a content security policy on every page (no outside hosts, no framing, no plugins); CSV exports
  can no longer carry spreadsheet formulas (titles and column names included; plain numbers stay numbers); registry
  letter bodies are sanitised like documents; a new password or deactivation signs the user out everywhere else; an
  access sweep of every page as plain staff and as an ICT officer found no leaks; `composer audit` and `npm audit` clean.
- **Backups** (`app/Services/System/BackupService.php`): `php artisan eoffice:backup`, nightly at 01:30: one zip in
  `storage/app/backups` with the database (SQLite copy, or a MySQL/MariaDB dump written by PHP, so no `mysqldump` is
  needed) and every stored file; AES-256 encrypted with `EOFFICE_BACKUP_PASSWORD`; kept `EOFFICE_BACKUP_KEEP_DAYS`
  (14) days; optionally copied to `EOFFICE_BACKUP_COPY_TO`. Super Admins are notified if one fails.
  *Admin → Backups*: the list, the last attempt, **Back up now** (run by the scheduler within a minute, so a large backup
  is not cut short), and downloads (password asked again; logged).
- **Restore** (`app/Services/System/RestoreService.php`): `php artisan eoffice:restore <file>` takes the e-Office offline,
  makes a safety backup, replaces the database, moves the present files aside (not deleted) and puts back the backup's.
- **System health** (`app/Services/System/SystemHealth.php`): *Admin → System health* and `php artisan eoffice:check`
  check the environment, debug mode, HTTPS and secure cookies, email, PHP and its extensions, writable folders, disk
  space, the scheduler (a heartbeat every minute), the queue and failed jobs, backups, demo users, Super Admins and
  two-step sign-in. The command exits with an error if a check fails.
- **Documents**: [`DEPLOY.md`](DEPLOY.md) (cPanel installation, `.env`, cron, HTTPS, email, two-step sign-in, backups
  and restoring, go-live checklist, updating, troubleshooting) and [`USER-GUIDE.md`](USER-GUIDE.md) (for staff, by post
  and by unit, and for ICT administrators). `.env.example` is now in the repository (it was excluded by mistake).

### Upgrading an existing install to Phase 10

```bash
php artisan migrate        # two-step sign-in columns on users
php artisan optimize
php artisan eoffice:check  # see what is left to set up
```

Then, in `.env` (and `php artisan optimize` again):
- `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, and `SESSION_SECURE_COOKIE=true` once on HTTPS.
- `EOFFICE_BACKUP_PASSWORD` (write it down with `APP_KEY` and keep both off the server), and optionally
  `EOFFICE_BACKUP_COPY_TO`.
- `EOFFICE_TWO_FACTOR_RANKS` if two-step sign-in should cover fewer ranks (by default everyone). Tell all staff before
  switching to production: they will be asked to set it up at their next sign-in.

### Upgrading an existing install with the changes after Phase 10

These changes came from the review of the gaps:
- the road tax lists can be edited;
- TCC applications are file work, and the certificate itself comes from the TCC platform;
- taxpayer registration is kept as records of the registration on TMS;
- tax auditors can read the taxpayer register;
- two-step sign-in covers every rank;
- the remaining deadlines are settings.

```bash
php artisan migrate                                      # road tax lists; TCC minutes, adjustments and who holds each file
php artisan db:seed --class=RolesAndPermissionsSeeder   # tax auditors may read the taxpayer register
php artisan optimize
```

- **Road tax lists:** the kinds of paper, offences and kinds of vehicle already in use become the built-in entries.
- **TCC files:** open applications are put with the officer who received them; those recommended go to the Director of
  the tax administration department, who approves.
- **Old certificates:** the e-Office no longer prints or verifies certificates. Their QR codes no longer check, but
  the codes stay on record.
- **Registration records:** existing records keep their status, now worded as TMS registration.

## What Phase 11 contains: management meetings

**Meetings** (sidebar → *Meetings*) is for the Service's committees: the Executive Management Committee, the
management meeting, a directorate's meeting. Everything that happens around a meeting is office work: the notice, the
agenda, the papers, the minutes, the chair's approval and the follow-up of what was decided.

- **Committees** (*Meetings → Committees*): a Director or above (or an administrator) sets one up with a **chair**, a
  **secretary**, **members** and the **file** the minutes go into. The chair and the secretary keep it up to date.
  Members see their committees; others do not.
- **Calling a meeting:** the chair or the secretary prepares it: date, time, venue and the agenda. The meeting gets a
  number (`KTIRS/EXCOM/MTG/2026/0001`). Everyone on the committee is on the list; others can be invited. From the
  second meeting on, the agenda starts with *Confirmation of the minutes of the last meeting* and *Matters arising*,
  and the open action points are shown under it. *Any other business* is always last. While it is being prepared
  only the chair and the secretary see it; **Send the notice** tells everyone and gives a notice with the agenda (PDF).
  A change of date or venue after the notice tells everyone again.
- **Agenda and papers:** members may **propose items** until the meeting starts. The secretary is told and accepts
  or declines them (with a reason, which the member is told). Papers are attached to an item by the chair, the
  secretary, the presenter or whoever proposed it.
- **After the meeting:** the secretary records it as held (proposals not decided are declined), records
  **attendance** (present, apology, absent) and who chaired, writes the **minutes and the decision for each item**
  and the **action points** (what, who, by when: by default 10 working days). The draft minutes (PDF) say DRAFT.
- **Approval:** the secretary sends the minutes to whoever chaired, who approves them or returns them with a note.
  Approved minutes are **filed** in the committee's file as a PDF, everyone on the list is told, and each owner is
  told of their action points. Action points are not shown to owners before the minutes are approved.
- **Follow-up** (*Meetings → Action points*): owners see their action points (and the decision behind each), record
  progress and mark them done. The chair and the secretary can reopen one or give it to someone else with a new due
  date. Owners see their action points without seeing the rest of the meeting.
- **Reminders** (weekdays): the day before a meeting; action points due in two working days, and overdue ones (the day
  after they fall due, then on Mondays); proposals waiting for the secretary; minutes not sent within 5 working days
  of the meeting; minutes waiting for the chair; and on Mondays the overdue count for the committees each chair and
  secretary runs.
- **Reports** (for chairs, secretaries and the EC): meetings and minutes by committee (late minutes, working days to
  approval), action points by owner (done, done on time, open, overdue) and open action points; CSV and PDF.
- **Who sees what:** members and those invited see the meeting once the notice is out; the EC sees every committee;
  action point owners see their action points. Approved minutes in a file follow the file's own access.
- **Settings** (*Admin → Settings → Meetings*): the default time for an action point and the time to send minutes.

The demo has the Executive Management Committee (the EC chairs, the P.A. to the EC is secretary, the four Executive
Directors are members) with last month's minutes approved (an action point done, one overdue, one open) and the next
meeting called for this week with an item proposed by an Executive Director; and the AGSD management meeting (the
Director chairs, DEMO-0017 is secretary) with one meeting approved, last week's minutes waiting for the Director's
approval and the next meeting being prepared.

### Upgrading an existing install to Phase 11

```bash
php artisan migrate      # committees, meetings, agenda items, attendance, action points
php artisan optimize
```

No roles to add: who may do what follows from the committee (chair, secretary, member) and the rank.

## What Phase 12 contains: correspondence tracking

**Correspondence** (sidebar → *Correspondence*) follows up the replies of the EC's office and each ED's office. It sits on
the letters already in the e-Office: nothing is typed twice.

- **Replies we owe:** on an incoming letter's page, the office (the EC or the ED, and their P.A.s) answers *Does it
  need a reply?* with a **due date** (by default 10 working days from receipt, 3 if the letter was logged as urgent)
  and the **officer** who prepares the reply (by default whoever holds the letter). The officer is told; if they cannot
  open the letter they are copied in.
- **Done by itself:** when a letter written with *Reply by letter* (or *Write the reply*) is **dispatched** by
  Registry, the reply is recorded as sent, on time or late. A reply that went another way (phone, a meeting, a letter
  outside the e-Office) is **closed** with a reason and a note; a reply already in the e-Office can be **linked** by its
  reference.
- **Chasers:** the office **chases** the officer (they are told, and the chase is counted), **changes the due date**
  (with a reason), or **gives it to someone else**. The officer **records progress**.
- **Replies we await:** on one of our letters (approved or dispatched), *Do we expect a reply?* sets the date we expect
  an answer by (by default 15 working days from dispatch) and who follows it up. *Write a reminder letter* starts a
  letter to the same addressee; a reminder by phone is recorded. When Registry logs their letter and types our
  reference in *In reply to our letter*, it is linked and the office is told; otherwise it is linked by hand.
- **Reminders** (weekdays): officers, of replies due in two working days; the officer and the office's P.A.s, of replies
  overdue and replies we await past their date (the day after, then on Mondays); and on Mondays each EC and ED, of how
  many of their office's are overdue.
- **Lists and reports:** *Replies we owe* and *Replies we await* (open, overdue, due in 5 working days, answered,
  closed; officers see only theirs). Reports for the offices (the EC: all): replies by office (on time, late, still
  open, working days to reply), replies owed by officer, and everything still open; CSV and PDF.
- **Settings** (*Admin → Settings → Correspondence*): the working days for a reply, an urgent reply, and a reply we await.

The demo has, for the EC's office: the Ministry of Finance's urgent request with the Director of Field Operations
(overdue, chased), a House of Assembly committee's request replied to on time, and a forum invitation closed (answered
by phone); for the ED, Revenue Operations' office: an objection with the Director of Personal Income Tax (due soon),
the workshop invitation to the Traders Association (past the date to confirm, a reminder recorded) and a request to
FIRS whose reply Registry logged with our reference.

### Upgrading an existing install to Phase 12

```bash
php artisan migrate      # reply trackers and their history
php artisan optimize
```

No roles to add: the EC, the EDs and their P.A.s run their office's follow-up; officers see the replies given to them.

## What Phase 13 contains: the office diary

**Diary** (sidebar → *Diary*, for the EC, the EDs and their P.A.s) keeps the engagements of each EC's and ED's office.

- **Engagements:** an **appointment** (a visitor, a courtesy call), a **meeting**, an **event** or function, or time
  **away** (travel, leave: whole days). Each has a date and times, a venue, who it is with and their contact, notes for
  the office (printed on the programme, not shown to others), and the letter or memo it relates to. On an incoming
  letter's page, *Add to the diary* starts one from the letter (an invitation, say).
- **Staff invited** are told, and told again if it **moves**, if they are no longer needed, or if it is **cancelled**
  (with the reason). They see it under *My appointments* and on their dashboard.
- **Clashes:** a booking that overlaps another engagement, or a committee meeting the principal is called to, is
  refused with what it clashes with, unless the office ticks *Book it anyway*.
- **Committee meetings** (Phase 11) the principal chairs or is called to appear in the diary by themselves once their
  notice is sent.
- **The week** of the office, with today marked, and the **day's programme** as a PDF on the letterhead for the
  principal's desk. The EC can also book, change and cancel in the EDs' diaries; the ED and their P.A.s are told.
- **Appointment requests:** any member of staff asks the EC or an ED for an appointment (subject, purpose, a day and a
  time of day they prefer, how long). The P.A. **books** it (the person is told the time, with a message) or
  **declines** it with a reason; the person can withdraw it until it is answered.
- **Visitors register:** the P.A. signs a visitor in (name, organisation, phone, purpose, visitor tag, the appointment
  they came for); the principal is told someone is waiting. Then **seen**, **sent to another officer** (who is told), or
  **left without being seen**, and signed out. Search by name, organisation or purpose, or look at any day.
- **Registry's front desk** (sidebar → *Records → Visitors (front desk)*) signs visitors in for any office (the EC's or
  an ED's), choosing the office or an appointment expected today; the principal and their P.A.s are told someone is
  waiting at the front desk. The office records whether they were seen; the front desk signs them out as they leave.
- **Morning notice** (weekdays): each EC and ED, and their P.A.s, get the day's programme; staff invited to something
  today are told; the P.A.s are reminded of requests waiting two working days or more.
- **Reports** (the offices; the EC: all): the visitors register, engagements by office (appointments, meetings,
  events, working days away, held, cancelled, visitors), and appointment requests (booked, declined, working days to
  answer); CSV and PDF.

The demo has, for the EC's office: a briefing with the EDs (held), today a courtesy visit by the Traders Association
(with its visitors signed in) and a review of the IGR returns, a stakeholders' forum and a booked appointment with the
Director of Administration the next working day, a meeting cancelled, two days away in Abuja the week after, and the
Executive Management Committee meeting; requests from the Director of Personal Income Tax (waiting), and from an officer
(declined); visitors seen, sent to a Director, left, and one waiting. For the ED, Revenue Operations' office: the Area
Revenue Controllers' review, a request from the Funtua controller, a visitor seen, and one signed in at Registry's
front desk and waiting.

### Upgrading an existing install to Phase 13

```bash
php artisan migrate      # diary entries, appointment requests, visitors
php artisan optimize
```

No roles to add: the EC, the EDs and their P.A.s keep their office's diary; everyone else can ask for an appointment.

## What Phase 14 contains: travel and imprest

**Travel** (sidebar → *Staff → Travel*, for everyone) takes a trip on duty from the request to the retired advance.

- **Asking:** the reason and purpose, destination (within Katsina State, elsewhere in Nigeria, or abroad), the
  kilometres covered there and back (within Nigeria), the dates, the means
  of travel, the fare and other costs, and the invitation: a letter in the e-Office (on an incoming letter's page,
  *Ask to travel* starts the request from it) or papers attached. A P.A. may ask for their principal. A second trip
  for the same person over the same days is refused.
- **The allowance** is worked out as the request is typed: the nights away times the rate per night for the
  traveller's grade level (from their HR record; by rank where there is none) and where they are going. The
  **allowance rates** (*Travel → Rates and settings*) are bands of grade levels with a rate within the State, elsewhere in
  Nigeria and abroad. Everyone reads them; the Director of Administration & General Services and the heads of its
  units, and Super Admins, change them. A request keeps the rate it was
  made at. The rates seeded are **samples**: set them to the rates in force.
- **Day trips** (out and back the same day) get a share of the night rate: the share for the kilometres covered there
  and back, times the share the reason for the trip carries. Both lists are on the rates page and kept by Administration &
  General Services (its Director and heads of units) and Super Admins. The samples: under 50 km nothing, 50–149 km 25%, 150–299 km 50%, 300 km and over 75%; meetings,
  field work and court appearances carry 100%, training and delivering or collecting documents 50%. So an officer on
  GL 08 driving 320 km to Funtua and back for an enforcement drive gets 75% of ₦12,000, ₦9,000. A reason may be taken
  out of use; past requests keep it. A trip planned for nights that comes back the same day is retired at the day rate.
- **Recommendation and approval:** the head of the traveller's unit recommends (staff below Director); the ED over
  the directorate approves. The **EC** approves for the EDs, for travel abroad, and when the estimate reaches the
  threshold (*Travel → Rates and settings*, ₦1,000,000 to start). The EC's own travel needs no approval. Each is told
  in turn; either may turn it down with a reason. The traveller may cancel until an advance is paid.
- **The advance** (imprest): the traveller says how much they need (by default the estimate, or nothing). Finance &
  Accounts are told when it is approved and record the amount paid, the date and the voucher or transfer reference.
- **The report and the retirement:** once back, the traveller writes the report of the trip, gives the day they came
  back and what the fare and other costs came to, and attaches the receipts. The allowance is worked out again from
  the nights actually away (none: the day share); the balance is the advance less what was spent. Finance & Accounts **accept** it with the
  refund receipt or reimbursement reference, or **return it** for correction. A trip with no advance and nothing
  spent closes when the report is sent.
- **Papers:** the **approval to travel** (PDF, on the letterhead, with the allowance worked out and the date by which to
  retire) and the **retirement statement** (approved against spent, the balance, the report).
- **The diary:** an EC's or ED's approved trip is put in their office diary as time away, and taken out if cancelled.
- **Reminders** (weekdays): requests waiting more than a working day to be recommended or approved; Finance &
  Accounts, of advances to pay for trips leaving within three working days, retirements to check, and (Mondays)
  advances not retired in time; travellers, the first working day after they are back, two working days before the
  retirement is due (*Travel → Rates and settings*: 10 working days after return to start), on the day, and weekly once
  overdue.
- **Reports** (Finance & Accounts, auditors and the EC: all; Directors and EDs: their directorates): the travel
  register, advances not retired (overdue, with Finance, not yet due), and travel spending by directorate (trips,
  nights, estimates, advances, spent, refunded, reimbursed); CSV and PDF.

The demo has requests waiting for the Director, Field Operations to recommend and for the ED, Revenue Operations to
approve; the Director, Field Operations' trip to Kano approved with the advance to pay; the ED, Revenue Operations'
trip to the Joint Tax Board in Abuja (asked by her P.A., approved by the EC, advance paid, in her diary); an advance
not retired in time (Daura); a day trip to Funtua with its day allowance, approved; a retirement with Finance to check (a refund due); one retired and reimbursed; one not
approved and one cancelled.

### Upgrading an existing install to Phase 14

```bash
php artisan migrate                              # travel requests, their history, the allowance rates, day trip rules
php artisan db:seed --class=TravelRateSeeder --force   # sample rate bands and day trip rules, only where there are none yet
php artisan optimize
```

No roles to add: Finance & Accounts (the *accounts* role) pay advances and accept retirements; auditors read
everything. The Director of Administration & General Services, the heads of its units and Super Admins set the
rates, the day trip rules and the two travel settings (days to retire, the EC threshold) under *Travel → Rates and
settings* (the directorate is `EOFFICE_TRAVEL_RATES_DIRECTORATE`, `AGSD` by default).

## What Phase 15 contains: internal audit

**Internal audit** (sidebar → *Internal audit*) is run by the Internal Audit unit of the EC's office (`IAU`, set by
`EOFFICE_INTERNAL_AUDIT_DEPARTMENT`). Its head, and anyone with the *internal audit manager* role, manage it;
*internal auditors* (the *auditor* role) carry out audits. The EC sees everything; heads of department, and EDs over
their directorates, see their units' audits, queries and findings.

- **The programme:** the head of Internal Audit drafts the year's programme and adds the audits planned (unit, kind,
  quarter and dates, objectives, lead and team), then submits it. The **EC approves** it or returns it with a note.
  An audit can be added after approval (it is noted on the programme's trail), or planned outside it as a special
  audit or investigation. Internal Audit does not audit itself. The programme prints on the letterhead.
- **An audit:** the lead (or a manager) starts fieldwork: the head of the unit and their ED are told, and from then on
  the unit sees the audit. Queries and findings are raised on it; the lead issues the report (a summary, with the full
  report attached); the head, the ED and the EC are told, and the **audit report** prints with every finding and the
  responses. A manager closes the audit once every finding is closed or its risk accepted. An audit not started by its
  planned start, or in fieldwork past its planned end, shows as **late**.
- **Audit queries** go to the head of the unit, or to the officer named; the reply is due in 10 working days (a
  setting; the auditor may set another number). The officer or the head replies with papers. Internal Audit closes it
  (satisfactory, or unsatisfactory with the reason), queries again with a new date, or (managers) **refers it to the
  EC**, who may then write on it. A query prints as a letter on the letterhead.
- **Findings** (observation, recommendation, risk, amount involved) go to the head of the unit for **management's
  response** within 10 working days (a setting): the action agreed, who does it and by when. The ED is told of a high
  risk. The owner or the head **reports it done** with evidence; Internal Audit **verifies** and closes it or sends it
  back. A manager may close a finding as a **risk management accepted**, with who accepted it and why.
- **Vouchers before payment** (*Settings → Internal audit*, **off** to start): when on, an approved payment voucher
  waits for Internal Audit before Finance & Accounts is told or can pay it. An auditor **passes** it (minuted on the
  voucher; Finance is told), or **holds and queries** it to the officer who raised it; it is passed once the query is
  closed. An auditor does not check a voucher they raised. The voucher's page shows where the check stands.
- **Reminders** (`internal-audit:reminders`, weekdays): replies due tomorrow and overdue, responses and agreed
  actions overdue (the unit); what is overdue, actions to verify and vouchers waiting (Internal Audit); on Mondays,
  audits running late.
- **Reports:** programme coverage by unit, audit queries (answered, on time, overdue, outcomes), findings and
  follow-up (by unit and risk, amounts), and voucher checks; heads of department run the queries and findings reports
  on their own units; CSV and PDF.

The demo has this year's programme (approved) with an audit of Stores closed, one of cash advances in Finance &
Accounts reported with findings at each stage (one waiting for the Director's response, one past its action date,
one reported done for Internal Audit to verify, one closed in the Stores audit), an audit of the Funtua office in
fieldwork with a query overdue and another replied, an audit of assessments not started on time, and next year's
programme waiting for the EC. The check of vouchers is switched on in the demo: one approved voucher waits for the
check and another is held on a query. Head of Internal Audit: DEMO-0061; auditors: DEMO-0062 and DEMO-0063.

### Upgrading an existing install to Phase 15

```bash
php artisan migrate                                          # programmes, audits, queries, findings, voucher checks
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # the internal audit manager role; auditors' new rights
php artisan optimize
```

Make sure the head of the Internal Audit unit is recorded (*Admin → Organisation*), and give the internal auditors
the *auditor* role. The check of vouchers before payment stays off until an administrator turns it on.

## What Phase 16 contains: procurement and assets

**Procurement** (sidebar → *Procurement*) is run by the Procurement unit of Administration & General Services
(`AGSD-PRC`, set by `EOFFICE_PROCUREMENT_DEPARTMENT` and `EOFFICE_PROCUREMENT_UNIT`). Its head, the head of the
department, and anyone with the *procurement manager* role manage it; *procurement officers* do the daily work. The
EC sees everything; the ED over Administration & General Services, and Internal Audit, see everything without acting;
heads of department and EDs see their own units' requests and orders.

- **A purchase request** is raised by anyone for their unit: goods, services or works, with the lines (quantity and
  estimated price), the date needed, the reason and the **budget line** (required once budget lines exist; it must be
  the department's own). The head of the unit **recommends** it (a Director's own request skips this). It is then
  **approved** by the Director up to ₦250,000, by the ED up to ₦2,000,000 and by the EC above that (both limits are
  settings). Nobody approves their own request: it goes a level up. The approver sees what is left on the budget
  line; with *budget control* set to *block* a request above it cannot be approved. A request can be rejected (with
  the reason) or withdrawn by the requester.
- **The needs check:** Procurement first checks whether Stores holds the items. If so, the request is closed as
  *supplied from Store* with a note telling the unit to raise a store requisition; otherwise it goes to sourcing.
- **Quotations** from active suppliers are recorded with a price for each line, the delivery time and the papers;
  the request page sets them side by side and marks the lowest. A **manager awards**. With fewer than 3 quotations
  (a setting), or not to the lowest, the reason must be written. Within the approved sum the **LPO** (goods and
  services) or **award of contract** (works) is issued at once; above it the award goes back to the approver at the
  level of the new sum, who approves it or returns it to sourcing.
- **The order** prints on the letterhead with the lines, the sum in words, the conditions and the signatures. It is
  due 14 days after issue (a setting) unless the quotation gave another delivery time, and shows as **late** after
  that. **Goods** are received by a storekeeper: each line may go straight into a store as a receipt voucher at the
  order price (part deliveries allowed; never more than ordered). **Services and works** are certified done by the
  head of the requesting department or unit. A manager may cancel an order nothing has been received on; the request
  goes back to be awarded again.
- **Payment:** once the goods are in or the work certified, a Procurement officer **prepares the payment voucher**:
  a draft KTT 44 voucher in the requesting department's name, with the supplier as payee (bank and account), the
  lines and the budget line. The requester (or the head) is told; it then goes through the voucher route as usual.
- **Suppliers register:** name, RC/BN number, TIN, contacts, bank details and what they supply. A manager may
  **suspend** or **blacklist** a supplier with the reason; such a supplier cannot quote or be awarded.
- **Fixed asset register:** furniture, buildings, generators, plant, office equipment and others, each with its own
  tag (`KTIRS/FA/GEN/0001`), place, department and custodian, cost, supplier and order. Items delivered on an order
  can be entered from the order line (several at once, each tagged). Assets are **moved** (to another office or
  custodian), **sent for repair** and back, their condition updated, and **disposed of**: asked by Procurement or the
  head of the department holding the asset, approved by a manager (not the one who asked) with the method and value.
  Heads see the assets their units hold.
- **Reminders** (`procurement:reminders`, weekdays): requests waiting for a recommendation or approval past 3 working
  days (a setting), needs checks and sourcing waiting, orders past their date, orders to pay and disposals waiting
  (Procurement); on Mondays, requesters whose order is late.
- **Reports:** requests (by department, and those waiting for a decision), spend on orders (by supplier and by
  department), outstanding orders and contracts (with those late), and the asset register (held, by category and by
  department; disposals in the period); heads of department run the requests and assets reports on their own units;
  CSV and PDF.

The demo has ten suppliers (one suspended, one blacklisted), requests at every stage (one recommended and waiting for
the Director, one for the needs check, one with two quotations, one awarded above the approved sum, one rejected), a
furniture order delivered with its 24 items in the asset register and the voucher drafted, a stationery order
delivered in part into the Main Store and late, a works contract late, a generator service certified and waiting for
its voucher, and an asset register of buildings, generators (one waiting for disposal), air conditioners (one under
repair), a safe and furniture. Head of Procurement: DEMO-0064; procurement officer: DEMO-0065.

### Upgrading an existing install to Phase 16

```bash
php artisan migrate                                          # suppliers, requests, quotations, orders, deliveries, assets
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # procurement officer and manager roles
php artisan db:seed --class=OrganisationSeeder --force          # the Procurement unit under Administration & General Services
php artisan optimize
```

Record the head of the Procurement unit (*Admin → Organisation*) and give its staff the *procurement officer* role.
The approval limits, quotations needed, delivery days and reminder days are under *Settings → Procurement*.

## What Phase 17 contains: discipline and training

**Discipline** (sidebar → *Staff → Discipline*) is confidential. Every opening of a case, letter or paper is logged.

- **A query** is issued to an officer in service by a head over them (the head of their unit, their Director or ED),
  by a discipline officer, by the Director of Human Capital Management or by the EC. Nobody queries themselves or the
  EC. It states what happened and the working days to reply (3 by default). The officer is told at once, and the
  query letter prints on the HCMD letterhead. *Issue a query* also appears on the staff record.
- **The reply** is written by the officer. A reply given on paper is recorded by a discipline officer. When the
  reply is in, or its date has passed without one, the issuer or a discipline officer chooses one of three courses:
  close with no further action, send for a decision with a proposed penalty, or refer to a **disciplinary panel**.
- **A panel** has a chair, members, and a hearing date, time and venue. The officer is invited to the hearing.
  The chair sends the panel's report with the penalty it recommends.
- **The decision.** The Director of Human Capital Management decides the minor penalties: none, caution, warning
  or reprimand. The EC decides heavier penalties, any case on an officer of Director rank or above, and any query
  the Director of Human Capital Management issued. If the Director of Human Capital Management chooses a heavier
  penalty, the case goes to the EC with that recommendation.
- **Appeals.** After a decision the officer may appeal to the EC within 10 working days. The EC upholds the
  decision, varies the penalty or sets it aside. If no appeal comes by that date, the case closes on its own.
  The decision and the appeal outcome go on the officer's HR record. The query, decision and appeal letters are
  filed in the officer's personal file when one is open.
- **Status changes are not automatic.** A suspension, retirement, termination or dismissal leaves an internal note
  for HR to change the officer's status on the staff record. A suspended officer cannot sign in.
- **Who sees what:**
  - The officer sees their own query, their reply, the hearing, the decision and their appeal.
  - The officer never sees internal notes, the consideration, who sits on the panel, or the panel's report.
  - The issuer, the panel, whoever decides, the heads over the officer, discipline officers, the Director of
    Human Capital Management and the EC see the whole case.

**Training** (sidebar → *Staff → Training*):

- **The plan.** HR (the HR role and the Director of Human Capital Management) draws up the year's training plan.
  Each programme has its kind, provider, dates, venue, places and cost per head. HR sends the plan to the EC, who
  approves it or returns it. Approval opens every programme for nominations and tells the heads of department.
  A programme added after approval opens at once, and the EC is told.
- **Getting a place:**
  - Any officer may **ask to attend**. Their head of unit recommends, then HR approves.
  - A head **nominates** their staff, and HR approves.
  - HR's own nominations are approved at once.
  - Places are counted. A place can be withdrawn until the programme starts. A cancelled programme withdraws
    everyone on it.
- **Attendance and reports back.** Once the programme starts, HR marks each officer attended or absent. Those
  who attended send a short **report back** with the certificate within 10 working days of the end. HR accepts it,
  and the training goes on the officer's HR record, or returns it.
- **My training** (*Nominations and my training*) lists the officer's own places and the training on their record.

- **Reminders:**
  - `discipline:reminders` (weekdays, 08:50) does these things:
    - closes decided cases whose time to appeal has passed;
    - reminds officers of replies due, and tells them, the issuer and the discipline officers when a reply is
      overdue;
    - tells the panel and the officer about a hearing on the next working day;
    - chases whoever holds the next step after 5 working days.
  - `training:reminders` (weekdays, 08:55) does these things:
    - chases heads and HR about requests, nominations and reports back waiting 3 working days;
    - reminds officers of training that starts on the next working day, and of reports back due or overdue;
    - tells HR about attendance not yet recorded.
- **Reports**, in CSV and PDF:
  - Disciplinary cases, for discipline officers, the Director of Human Capital Management and the EC: cases by
    department and by category, how they ended, penalties decided, and cases running late.
  - Training plan delivery, with places, attendance, reports back and cost.
  - Training by department.
  - Reports back outstanding.
- **Dashboard:** a *Discipline and training* panel with what waits for each person.

The demo has the following, all with fictitious names and facts:
- **People:** the Director of Human Capital Management (DEMO-0066) and a discipline officer (DEMO-0067).
- **Discipline:** twelve cases at every stage:
  - a query waiting for its reply (DEMO-0056) and one overdue (DEMO-0012);
  - a reply to consider;
  - a panel with a hearing coming up;
  - cases waiting for the decision of the Director of Human Capital Management and of the EC;
  - a decision open to appeal and an appeal with the EC;
  - cases closed in different ways, and one withdrawn.
- **Training:** this year's approved plan, with:
  - two programmes held (reports back accepted, one with HR, one overdue);
  - one past with attendance to record;
  - one cancelled;
  - two coming up, with a request for DEMO-0016 to recommend, a nomination for HR to approve, approved places,
    one not recommended and one withdrawn.

  Next year's plan is with the EC.

### Upgrading an existing install to Phase 17

```bash
php artisan migrate                                          # disciplinary cases, panels, training plans, programmes, nominations
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # the discipline officer role; HR manages training
php artisan optimize
```

Record the Director of Human Capital Management as the head of the HCMD department (*Admin → Organisation*). Give the
officers who handle discipline the *discipline officer* role. The days to reply, the days to appeal, the days before a
waiting case is chased and the days for a report back are under *Settings → HR discipline and training*. If Human
Capital Management has another abbreviation, set `EOFFICE_HR_DEPARTMENT` in `.env`.

## What Phase 18 contains: appraisal, promotion and ID cards

- **Appraisal**, once a year, in the manner of the APER form:
  - HR sets the year up with two dates (self-assessments by, reporting officers by) and opens it. Every officer
    in service with a login gets a form, except the Executive Chairman. Officers who join later are added with
    *Add officers who joined since*.
  - The e-Office names the officers on each form:
    - below Director: reported on by the immediate head, countersigned by the Director (or the ED, or the EC);
    - a Director: reported on by the ED, countersigned by the EC;
    - an ED: reported on by the EC, with no countersigning.

    HR can change them on any open form.
  - The officer fills in the self-assessment (duties, achievements, difficulties, training needed), saves a draft
    and sends it.
  - The reporting officer scores ten factors from 1 to 5, writes strengths, points to improve and comments, and
    says whether the officer is fit for promotion. They can also send the form back to the officer.
  - The countersigning officer agrees, or gives the overall score they think right, with a reason.
  - The officer then sees the scores and signs as seen: agreeing, or disagreeing with comments, which sends the
    form to HR to settle (HR may change the score). A form not signed within 5 working days is completed as seen.
  - The overall score is the average, or the countersigning officer's score. Ratings: Outstanding (4.5 and above),
    Very good (3.5), Good (2.5), Fair (1.5), Poor.
  - Heads over an officer can read the form; the officer cannot see the scores until the countersigning officer is
    done. HR can cancel a form (for example study leave all year) and close the year; forms still open then lapse.
  - The form prints on the letterhead (PDF).
- **Promotion:**
  - HR creates the year's exercise with the date it takes effect, then *Finds the officers due* by years on their
    grade (default: GL 1–6 two years, GL 7–13 three, GL 14 and above four). HR can add or remove officers.
  - For each officer the list shows what they lack: years on grade, an average appraisal score over the last two
    years below 2.5, an open disciplinary case, or a deferment, suspension or reduction in the last year.
  - Promotion to GL 7 and above needs a pass in the examination (60). GL 11 is passed over.
  - HR recommends each officer or not (a reason is needed to recommend an officer who lacks something, and to not
    recommend), sets the new grade, designation and rank, and sends the list to the EC.
  - The EC approves the list, ticking any officer not approved (with a note), or returns it to HR.
  - HR then *Puts it on the records*: grade level, step 1, designation, rank and date of present appointment change
    on the staff record, a promotion is added to the career history, each officer gets a letter numbered
    KTIRS/HCMD/PRM/YYYY/NNNN (PDF, signed for the Director of Human Capital Management) and is told.
- **ID cards:**
  - An officer asks for a card under *ID cards*: a first card, a renewal (when theirs expires within 30 days or
    has expired) or a replacement (lost, damaged or details changed). A card reported lost stops being valid at
    once.
  - HR approves or declines (with a reason). A card HR asks for on an officer's behalf is approved at once, and
    *Approve them all* covers every officer in service without a valid card. Each card is numbered KTIRS/ID/NNNNN.
  - HR prints the cards ticked: one card on card-sized pages (front, then back) for a card printer, several on A4
    to cut out. The card carries the photo on the HR record (needed to print), name, designation, department, staff
    number, the expiry date (4 years) and a QR code.
  - When the officer collects it, HR records the hand-over; any older card of theirs is marked replaced. HR can end
    a card as returned, lost or withdrawn (for example an officer who left).
  - The QR code opens `/id/{code}`, which says whether the card is valid, with the holder's details. The photo on
    the HR record is shown only to staff who sign in. The page follows the *verify mode* setting.
- **Reminders:** `hr:career-reminders` (weekdays, 08:58) does these things:
  - completes as seen the appraisals not signed by their date;
  - reminds officers of a self-assessment due on the next working day (and on Mondays of one overdue), and of a
    form to sign by the next working day;
  - chases reporting and countersigning officers once a form has waited 5 working days;
  - tells HR of disagreements to settle and forms with no reporting officer;
  - chases the EC for a promotion list waiting 3 working days;
  - tells HR of cards approved and not printed (3 working days), printed and not collected (10), and on Mondays of
    leavers still holding a card;
  - tells officers on Mondays when their card expires within 30 days.
- **Reports**, in CSV and PDF: appraisal progress by department (completed, in progress, late, average score and
  ratings); appraisal results (confidential); the promotion exercise with each officer's standing and outcome; ID
  cards by status, expiring, held by leavers, and officers without one.
- **Dashboard:** an *Appraisal, promotion and ID cards* panel; the staff record shows the officer's appraisal
  results and ID card.

The demo has the following, all with fictitious names and facts:
- **Appraisal:** last year's closed (completed, two lapsed); this year's open, with forms at every stage:
  self-assessments (some late, one draft), with reporting officers, with countersigning officers, waiting for the
  officer to sign (DEMO-0010), a disagreement for HR to settle (DEMO-0013), and completed.
- **Promotion:** this year's exercise put on the records (letters issued, one officer not approved by the EC);
  next year's list with the EC (DEMO-0001) for approval.
- **ID cards:** cards in use, one expiring within 30 days (DEMO-0014), one reported lost with its replacement
  asked for (DEMO-0012), one replaced after damage, cards asked for, approved to print (one officer still without
  a photo), one printed to collect, one declined and one returned. Plain placeholder photos are added for the
  officers with cards.

### Upgrading an existing install to Phase 18

```bash
php artisan migrate                                          # appraisal years and forms, promotion exercises, ID cards
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # HR manages appraisal, promotion and ID cards
php artisan optimize
```

The days to sign as seen, the days before a form is chased, the years on grade, the minimum score and years
counted, the examination grade and pass mark, the grade levels passed over and the card's life and notice days are
under *Settings → HR appraisal, promotion and ID cards*. Add passport photos to the staff records before printing
cards.

## What Phase 19 contains: letters and records

- **Letter and memo templates** (*Records → Letter templates*):
  - A template holds a kind of document (memo, letter, outgoing letter or report), a subject, a body and, for
    letters, the salutation. It is for everyone or for one directorate only.
  - Fields in curly brackets are filled in when the writer starts from it: `{date}`, `{author}`,
    `{author_designation}`, `{unit}`, `{office}`, `{organisation}`, `{org_short}`, `{chairman}`.
  - Parts in double square brackets, such as `[[name of taxpayer]]`, are for the writer to complete. A document
    with any left is kept as a draft and is not sent until they are filled in.
  - Writers pick a template at the top of *Compose*, or *Use* on the templates page. Registry (and the Super
    Admin) keep all templates; a Director keeps those of their own directorate. Removing one does not affect
    documents already written from it.
- **Emailing outgoing letters** (an upgrade of Phase 5):
  - The writer can name copies (cc) on an outgoing letter; Registry can change them when dispatching.
  - Registry chooses whether to send the enclosures with the signed copy. Files above the size limit (15 MB in
    all, by default) are left out and named in the email, so the addressee knows to ask.
  - Every email is logged on the dispatch (to, copies, files, sent or failed, by whom). *Email the letter again*
    sends it once more, to the same or another address.
- **Searching scans and attachments:**
  - The text of PDFs, Word files and plain text files is read when they are uploaded, in the background, and
    added to the search. Scanned pages and photographs are read by OCR when Tesseract is installed on the server
    (see DEPLOY.md); without it, typed PDFs and Word files are still read.
  - Each attachment shows whether its text was read (*Searchable*, *Searchable (read by OCR)*, *No readable
    text*, *Reading the text…*).
  - `php artisan records:read-attachments` reads the files uploaded before this phase (`--again` for those that
    gave no text or failed, `--now` to read them at once rather than in the queue).
- **One search** (the box at the top of every page, or *Search*):
  - Finds the words in documents (subject, reference, text, attachments), files and their papers, dispatches,
    circulars, meetings, staff, taxpayers, service desk cases, legal matters, purchase requests and ICT help desk
    requests. Every word must appear.
  - Each module keeps its own access rules: an officer only finds what they could open.
  - Results are grouped by module, with the words marked. Choose one module to see up to 50 of its results. The
    full documents search is still there (*Search documents with filters*).
- **Retention and archive** (*Records → Retention and archive*):
  - A rule for each kind of file: how many years after closing it is kept, then what happens: archive (kept for
    good), review or destroy. Defaults: personal 10 years (review), policy 10 (archive), subject 7 (review),
    taxpayer 6 (review), administrative 5 (destroy), legal 12 (review), project 7 (review), other 5 (review).
    Registry and the Super Admin can change them; closed files waiting get their new dates.
  - Closing a file sets the date its period runs out. *Coming due* lists closed files whose period has run or runs within
    90 days. Registry sends each to the archive (box, shelf), keeps it longer after review (with a reason), or puts
    it on a disposal list. *Dormant open files* lists open files with nothing filed for 3 years, worth closing.
  - A file in the archive is not reopened: a new volume is opened instead.
- **Destruction:**
  - Registry proposes a list of files with the reason and the method (shredding, pulping, burning or other).
    Files kept for good, files not yet due, files lent out and personal files of officers still in service are
    refused, with the reason.
  - The Executive Chairman approves or declines (with a reason; the files then go back to the list due).
  - Once done, Registry records the date and the witness. The files are marked destroyed on their movement
    cards, and the certificate of destruction (PDF, on the letterhead) lists them.
- **Reminders:** `records:reminders` (Mondays, 09:12) tells Registry how many files are due and which approved lists
  are still to be carried out, and tells the EC of lists waiting a week or more.
- **Dashboard:** Registry sees files due, dormant files, lists to carry out and attachments whose text could not be
  read; the EC sees lists waiting for approval.
- **Demo data:**
  - six templates (an acknowledgment, a request for documents from a taxpayer, a reminder of annual returns, an
    invitation to a meeting, a release for training and a monthly report);
  - seven old closed files: a policy file in the archive (box A-014), a cleaning contract file destroyed under an
    approved list, two files on a list waiting for the EC (DEMO-0001), and others due for review;
  - the text of the demo attachments read.

### Upgrading an existing install to Phase 19

```bash
php artisan migrate                                          # templates, attachment text, email log, retention rules, disposals
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # Registry keeps letter templates
php artisan records:read-attachments                         # queue the text of older attachments to be read
php artisan optimize
```

To read scanned pages, install Tesseract and Poppler on the server (`tesseract-ocr` and `poppler-utils`); see
DEPLOY.md. Reading scans, the OCR language and pages, the email size limit, and the retention notice and dormant
years are under *Settings → Letters and records*.

## What Phase 20 contains: public relations and security

Public Relations is the EC's unit PRU and Security is SEU (set by `EOFFICE_PR_DEPARTMENT` and
`EOFFICE_SECURITY_DEPARTMENT`). Their heads, and staff with the *PR officer* or *security officer* role, do the
work; the EC sees everything in both.

- **Requests to Public Relations** (*Ask Public Relations*, for every member of staff): a press release, publicity, a
  media appearance, coverage of an event, an advert, or other. The request goes to PR, who take it
  up (with the officer handling it) or decline it with a reason. A press release or campaign started from a request
  closes it when issued or completed. The requester and their head of unit follow it. PR has 2 working days to take
  a request up (a setting).
- **Press releases:**
  - Drafted by PR (from a request or a campaign, or on their own), with attachments and comments.
  - Sent for approval to the EC by default; *Settings → Who approves press releases* can make the head of PR the
    approver. The head's own releases still go to the EC. A release returned needs a note.
  - Once approved, *Issue* records the outlets it went to and any embargo. The signed release (PDF, on the
    letterhead with the PRU band, *FOR IMMEDIATE RELEASE* or the embargo, *- ENDS -*, the signer and the enquiries
    line) is then open to all staff. A release can be withdrawn with a reason; the PDF then says *WITHDRAWN*.
- **Publicity campaigns:** objective, audience, channels, dates and budget; sent to the EC for approval; calendar
  items under it; completed with a report and the reach, or cancelled (its planned items are cancelled too). The
  report is due 14 days after the campaign ends (a setting).
- **Publication calendar** (by month, filtered by channel): what goes out where and when (newspaper, radio, television,
  online, social media, print, event, other), the officer responsible, and whether it was done, missed or
  cancelled, with the outcome. Items not recorded after their day show as late.
- **Media coverage:** stories about the Service with the outlet, medium, date, tone (positive, neutral, negative)
  and attachments. A negative story, or one needing a response, tells the head of PR and the EC; the response is
  recorded on it. Directors and above can read coverage.
- **Gate log** (Security only): visitors, vehicles (with the plate number), deliveries, contractors and staff out of hours signed in at
  a gate, with the officer they came to see; *Sign out* as they leave; who is on the premises now. The gates are a
  setting (*Main gate, Back gate*).
- **Gate passes** (every member of staff): property leaving the premises (items, reason, whether it comes back and
  when). Approved by the head of the officer's unit (a head's own pass by their ED, an ED's by the EC); declining
  needs a note. Security lets it out at the gate and records its return; property not back on time is chased.
  The pass prints for the gate officer (PDF).
- **Incident reports** (every member of staff): theft, trespass, damage, fire, accident, assault, threat, lost
  property, something suspicious or other, with the severity, place and time. Security is told; a high or critical incident also tells the EC.
  Security assigns an officer, records whether the police were told (station and reference), and the head of
  Security (or the EC) closes it with findings and the action taken; the reporter is told. It can be reopened.
  The report prints on the letterhead (PDF).
- **Keys register:** keys with their tag, label, place, copies and who keeps the spare (the register is kept by
  the head of Security). Security signs a key out to an officer; it is due back at 18:00 the same day (the time is a setting;
  after that time, the next day). Keys returned, lost (the key cannot go out again until found) and the history of
  each key.
- **Reminders:** `pr:reminders` (weekdays, 09:02) tells PR of requests not taken up, releases waiting for approval,
  calendar items today and not recorded, coverage needing a response and campaign reports due.
  `security:reminders` (weekdays, 08:17) chases property not back on gate passes and incidents not assigned;
  `security:reminders --keys` (weekdays, 18:40) tells holders of keys not returned, and Security.
- **Reports:** PR: releases, requests, coverage and campaigns; Security: the gate log, gate passes, incidents and
  keys; each by dates, with CSV and PDF export.
- **Dashboard and sidebar:** PR and Security see their own panels and sections; the EC sees releases and campaigns
  to approve and serious incidents; every member of staff has *Ask Public Relations*, *Press releases*, *Gate
  passes* and *Report an incident*.
- **Demo data:** DEMO-0068 (head of PR), DEMO-0069 (PR officer), DEMO-0070 (head of Security), DEMO-0071 and DEMO-0072
  (security officers). Three requests, three releases (one issued, one with the EC, one draft), two campaigns with
  their calendar, three stories (one negative needing a response), eight keys (one out and late), five gate entries,
  four gate passes (one to approve by DEMO-0051, one overdue for DEMO-0035) and three incidents.

### Upgrading an existing install to Phase 20

```bash
php artisan migrate                                          # PR and Security tables
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # PR officer and security officer roles
php artisan optimize
```

Then make the head of Public Relations and the head of Security the heads of PRU and SEU (*Admin → Directorates*),
and give their staff the *PR officer* or *security officer* role. Who approves press releases, the gates, the key
return time and the other periods are under *Settings → Public Relations and Security*. If the units have other
abbreviations, set `EOFFICE_PR_DEPARTMENT` and `EOFFICE_SECURITY_DEPARTMENT` in `.env`.

## What Phase 21 contains: non-tax revenue and planning

Non-Tax Revenue is the department NTRD and Planning, Research & Statistics is PRSD (set by `EOFFICE_NTR_DEPARTMENT`
and `EOFFICE_PLANNING_DEPARTMENT`). Their Directors, and staff with the *non-tax revenue officer* or *planning
officer* role, do the work.

- **The register of MDAs** (*Non-Tax Revenue → MDAs*): each ministry, department or agency that collects fees for the
  State, what it collects, whom to write to, whether it sends a return each month or each quarter, from which period,
  and the desk officer who follows it up. An MDA that stops collecting is marked so and owes nothing more.
- **Returns:** a return for each period (collected, paid into the State's account, the receipts or tellers, the
  papers), due on the 15th of the following month (*Settings*). Another officer, or the Director, checks it: accepts
  it or queries it with a note, which goes back to the desk officer; corrected figures send it back to be checked.
  *Returns* lists those waiting to be checked; *MDAs → Behind* those with periods outstanding.
- **Follow-up:** *Send a reminder letter* for the periods outstanding gives a numbered letter on the letterhead
  (NTRD/REM) for the Director to sign, with a date to reply (14 days); the letter is closed by itself once those
  returns come in. Calls, visits, meetings and letters in or out are logged with a date to follow up.
- **The annual plan** (*Planning → Annual plan*): Planning drafts each year's plan, its activities by unit (objective,
  indicator, target, quarters, budget) and sends it to the EC, who approves or returns it with a note. Once approved,
  the head of each unit reports progress on its activities each quarter (status, per cent done, the evidence); the
  plan prints on the letterhead (PDF). Heads of units see their own activities; the EC, EDs and Planning see it all.
- **Requests for data:** any member of staff asks Planning for data (*Ask for data*); Planning logs requests from
  outside the Service from their letters. Requests are numbered (PRSD/DR), due within 5 working days unless a date is
  given, assigned to an officer, and closed when the data is sent or the request declined. Data for a body outside the
  Service goes first to the Director of PRS (or the EC, by setting) for approval to release.
- **Figures for the EC** (*Planning → Figures for the EC*, for the EC, EDs and Planning): one page for a month:
  revenue collected against target for the month and the year, office returns accepted, non-tax revenue paid in by
  MDA and returns outstanding, the plan by unit, and office work waiting today (documents held too long, replies owed,
  meeting actions, audit findings, purchases, trips to retire, help desk, incidents, requests for data, staff and
  leave). Exported as CSV or PDF.
- **Reminders:** `ntr:reminders` (weekdays, 09:06) tells desk officers of follow-ups due, officers of returns waiting
  more than 5 working days to be checked, and, on Mondays and the day after returns fall due, desk officers and the
  Director of MDAs behind. `planning:reminders` (weekdays, 09:08) tells heads of units at the start of each quarter,
  and on the last of the 10 days allowed, which activities still need a report; officers of requests for data due
  tomorrow or late; approvers of data waiting for release; and, on Mondays, the EC of a plan waiting.
- **Reports:** Non-Tax Revenue: remittances by MDA, returns outstanding, follow-up; Planning: the plan, progress
  reports, requests for data; each by dates, with CSV and PDF export.
- **Dashboard and sidebar:** both units see their own panel and sections; the EC sees the plan to approve and the
  figures; every member of staff has *Ask for data*, and heads of units *Annual plan*.
- **Demo data:** DEMO-0073 (Director, Non-Tax Revenue), DEMO-0074 (officer), DEMO-0075 (Director, PRS), DEMO-0076
  (planning officer). Six MDAs (one quarterly, one no longer collecting) with their returns since June, one waiting to
  be checked and one queried, one MDA behind with a reminder letter past its reply date; this year's plan approved,
  with progress by six units (one at risk, one behind, one done) and next year's with the EC; five requests for data
  (one from DEMO-0013, one from outside waiting for DEMO-0075's approval). DEMO-0068, the head of PR, is now Maimuna
  Bashir, so no two demo Directors share a name.

### Upgrading an existing install to Phase 21

```bash
php artisan migrate                                          # MDAs, returns, follow-up, plans, requests for data
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # non-tax revenue and planning officer roles
php artisan optimize
```

Then make the Directors of Non-Tax Revenue and of Planning, Research & Statistics the heads of NTRD and PRSD
(*Admin → Directorates*), give their staff the *non-tax revenue officer* or *planning officer* role, and add the MDAs.
The due day of returns, the days to check them and to reply to a reminder, the days to report on the plan and to
answer a request for data, and who approves releasing data are under *Settings → Non-Tax Revenue and Planning*.

## What Phase 22 contains: finishing touches and go-live checks

- **A strict content security policy.** Pages no longer run any inline script: `script-src 'self'`, without
  `unsafe-inline` or `unsafe-eval`. The page behaviour moved into `resources/js/components.js` (Alpine's CSP build:
  forms with running totals, pickers, tabs, the travel and vehicle forms, and more), and confirmations, prompts,
  printing and *change to submit* are `data-` attributes handled there. A test fails if a view adds an `on…=`
  handler, an inline `<script>` or `@js(` (use `@jsv(` for JSON in an Alpine attribute).
- **The EC's P.A. and the EDs' diaries.** The Executive Chairman's P.A. can add, change and cancel engagements in an
  ED's diary, as the EC can; the ED and the ED's P.A. are told it was booked "for the Executive Chairman". An ED's
  P.A. still cannot touch the EC's diary.
- **Approval before ICT equipment is disposed of.** An ICT manager proposes disposing of an item (the method and the
  reason); the approver (*Settings → ICT help desk*: the EC by default, or the ED supervising ICT, or the Director)
  approves it or keeps it on the register with a note, and the proposer is told. Only then can the disposal be
  recorded, on or after the approval date. The item's history shows each step.
- **Payments into the State account** (*Revenue → State account*, for Revenue Accounting): each payment from the
  collection accounts into the State's account, by month and revenue head (bank, account, transfer reference,
  amount; numbered RAD/SAP). The month's schedule (RAD/SCH) compares what the offices' accepted returns say was
  collected with what was paid in, by head; once the month has ended Revenue Accounting prepares it, the Director of
  Revenue Accounting (the EC if the department has no head) certifies it, which closes the month to new payments; it
  prints as a letter to the Accountant-General (*Settings → Revenue*), is marked sent and, later, acknowledged with
  the reference. A certified schedule not yet sent can be opened again with a reason. Collections are due in the
  State account by the 10th of the next month (*Settings*); `revenue:remittance-reminders` (weekdays, 07:54) tells
  Revenue Accounting of months not fully paid in or without a schedule sent, the day after the due date and then on
  Mondays. A *State account* report, a dashboard panel and a sidebar count of schedules to certify.
- **Text message (SMS) alerts.** Anyone who gives a phone number can tick *Text me (SMS) for what cannot wait* on
  their profile: an urgent or very urgent document arriving in their inbox, a visitor waiting to see them, and a
  serious (high or critical) security incident. The driver is set in `.env`: `log` (the default) sends nothing and
  writes the text to the log; `http` posts to a generic SMS gateway (`SMS_HTTP_URL`, a bearer token, configurable
  field names). Every text is recorded; *Admin → System health* shows the driver, the latest texts with their result,
  and *Send a test text to me*.
- **MySQL.** The whole test suite and the demo seed run on MariaDB 10.11 as well as SQLite. Two index names were over
  MySQL's 64-character limit, and one Stores report used a reserved word unquoted; both fixed.
- **Demo data:** DEMO-0077 (Director, Revenue Accounting) certifies schedules; DEMO-0036 (Revenue Accountant) has six
  months of payments, three schedules acknowledged, one sent, the month before last paid in short and waiting for
  DEMO-0077, and last month part paid. One ICT item disposed of after the EC's approval and one proposed and waiting
  for DEMO-0001. DEMO-0001 and DEMO-0032 asked for text alerts (see *System health* after a few actions).

### Upgrading an existing install to Phase 22

```bash
php artisan migrate                       # disposal approval, State account payments and schedules, SMS opt-in and log
npm ci && npm run build                   # only if you build the assets yourself (public/build is in the repository)
php artisan optimize
```

Then make the Director of Revenue Accounting the head of RAD (*Admin → Directorates*) and check the due day and the
addressee under *Settings → Revenue*, and who approves ICT disposals under *Settings → ICT help desk*. For real text
messages add the `SMS_*` settings from `.env.example` to `.env` (`SMS_DRIVER=http` and the gateway's URL and token),
run `php artisan optimize`, and use *Send a test text to me* on *Admin → System health*. ICT items already proposed for
disposal before this update need the approver's decision before the disposal can be recorded.

## What Phase 23 contains: the look of the earlier KTIRS-DAS system

- **The staff ID card in the old design.** A portrait card (CR80, 54 × 85.6 mm), front and back:
  - Front: the blue band with the logo, "Official staff identification", the name of the Service and the line under
    it; the photo (or the officer's initials); the name, designation and staff ID number; the Directorate, the
    department and unit, the employment date, the expiry date and the blood group; the card number in the foot band.
  - Back: *Important information* (the terms), the staff ID and the emergency contact and phone (the first next of
    kin on the HR record), the QR code to check the card, the address of the Service, and the signature, name and
    title of the person who signs the cards (the Executive Chairman unless another name is set).
  - One card prints on two card-sized pages for a card printer; several print on A4, nine to a page, the backs
    mirrored for two-sided printing.
  - The card's page shows it: as printed, or, before printing, as it will print from the HR record now. What a card
    shows is fixed when it is printed; a card printed before this update takes the new lines from the record.
  - *Settings → ID card design*: the two colours, the line under the name of the Service, the terms, and the name and
    title of the signatory. The signature is uploaded with the logo and the stamp.
- **Blood group** on the HR record (one of the eight groups), seen by HR and the officer, and printed on the card.
- **Screens in the old style.** The sidebar shows the person signed in, their role and their office, the page they
  are on marked in gold, and *Sign out* at the foot. Every page has a trail (Home / section / list) and a large
  title. The dashboard opens with a banner (the Service, a greeting, the person's role and office, the date), the
  figures with icons, and *Quick actions* (new memo, leave, requisition, travel, ID card, HR record, signature,
  search). The sign-in page is in two halves, as before. The Inter font is served by the e-Office itself.
- Kept as they were: the official letterhead, the internal memo and the KTT 44 payment voucher (the samples given).

### Upgrading an existing install to Phase 23

```bash
php artisan migrate        # blood group on the HR record
php artisan optimize
```

`public/build` is in the repository (with the font). Then upload the signature for the cards and check the colours
and wording under *Admin → Settings → ID card design*, and add blood groups to the staff records.

## What Phase 24 contains: attendance

- **Clocking in and out.** Every officer with a login and an HR record clocks in and out on *Attendance* or from the
  dashboard banner. The day's times, time worked, minutes late and minutes left early are recorded with the
  computer's address. *Settings → Attendance*: the working hours (08:00–16:00), the minutes of grace (15), the
  working days to explain (2), which ranks do not clock in (the EC by default; or the EC and EDs; or also the
  Directors; or nobody), and, if wanted, the office networks clocking in is allowed from (addresses or ranges,
  e.g. `10.20.0.0/16`; blank allows anywhere).
- **The start date.** *Mark absences from* (a date) switches the rules on. Before it, clocking in only records times;
  from it, lateness beyond the grace, leaving early, absence and a missing clock-out become exceptions.
- **Closing the day.** After hours on working days (`attendance:close-day`, 17:35), everyone who must clock in and
  did not is marked *on leave* (granted leave), *outside duty* (confirmed outside duty, or approved travel), or
  *absent*. A clock-in with no clock-out is an exception. Weekends and the public holidays in Settings are skipped.
  A missed day can be closed with `php artisan attendance:close-day --date=YYYY-MM-DD`.
- **Explaining and deciding.** The officer is told and explains on *My attendance* within the days allowed. HR
  (*Exceptions*) decides: excused, official duty outside, counted as a day of annual leave (an absence only), warned,
  query (issued from Discipline) or no further action. Excused, outside duty and leave clear the day. HR never
  decides on their own attendance.
- **Official duty outside the office.** An officer says where and why (up to 31 days, up to 30 days back); their head
  (or the ED over them, or the EC) confirms it. A head recording it for someone under them confirms it at once.
  Confirming it clears absence and lateness on those days.
- **Recording a day.** HR, or a head for the people under them, records or corrects a day (no computer, a forgotten
  clock-in), with the reason. The record shows who entered it; absence or lateness that no longer stands is closed.
- **Registers and reports.** The daily register (who came, when, who is away; CSV), the monthly register (a code for
  each officer and day: P present, L late, A absent, LV leave, OD outside duty, E excused; CSV and an A4 landscape
  PDF), and the summary for any period (days present, late, absent, on leave, on duty outside, minutes late, average
  arrival, share on time; CSV). HR, internal audit and the EC see everyone; heads see their own people.
- **Reminders.** `attendance:reminders` (weekdays, 09:10): explanations due today, explanations for HR to decide and
  those not given in time, outside duty waiting more than a day for the head.

### Upgrading an existing install to Phase 24

```bash
php artisan migrate                                               # attendance days, exceptions, outside duty
php artisan db:seed --class=RolesAndPermissionsSeeder --force     # "manage attendance", "view attendance"
php artisan optimize
```

Then, under *Admin → Settings → Attendance*, check the hours and the ranks that do not clock in, set the office
networks if clocking in should only work in the office, and set *Mark absences from* to the day attendance starts
counting. Until that date is set nobody is marked absent.

## What Phase 25 contains: directives and tasks

- **Who directs whom.** The EC may give a directive to anyone; an ED to the departments they supervise; a Director
  to their department; a head of unit to their unit and the units under it. A P.A. or anyone with a current
  delegation gives and follows up directives in the principal's name (*New directive*, *Directive from*). Each
  directive has a number (e.g. `KTIRS/EC/DIR/2026/0001`), a subject, the instruction, urgency, a due date (10
  working days by default, 3 if urgent; *Settings → Directives and tasks*), papers, and may be linked to a document.
- **Each officer's part.** Opening the directive acknowledges it. The officer records progress, then reports it done
  with what was done and any evidence; the issuer accepts it or returns it with what more is needed. When every part
  is accepted the directive is completed. The issuer can add officers, change the due date, close it (parts not
  accepted are closed) or withdraw it, and both sides can add notes with papers. Everything is in the history.
- **Passing a part on.** An officer who heads others can give their part, or a piece of it, to someone under them
  as a task; the task shows the directive it came from and the directive shows who it was passed to. The officer
  stays answerable and reports their part done themselves.
- **Tasks.** Anyone keeps tasks for themselves (only they see them; *Done* finishes them). Heads give tasks to
  officers under them: the officer starts, records progress and reports it done with a note and evidence; whoever gave
  it accepts or returns it, can change the title, dates and urgency, give it to someone else (it starts afresh), or
  cancel it. *Tasks* shows a board (to do, in progress, for review, done in the last 14 days) or a list; *Given by me*
  and *My team* show what heads have given.
- **The report.** *Directives → Report* (EC, EDs, Directors, heads): for each officer under you, over a period, the
  directive parts and tasks given, completed, finished late and overdue now, and the share done on time (CSV).
- **Where it shows.** *Directives* and *Tasks* in the sidebar with counts, a *Directives and tasks* panel and a
  *New task* button on the dashboard.
- **Reminders.** `directives:reminders` (weekdays, 08:52): one note to each officer with parts and tasks overdue or
  due by the next working day, and one to each issuer with work reported done and waiting longer than the review
  period (2 working days).

### Upgrading an existing install to Phase 25

```bash
php artisan migrate      # directives, their parts and history; tasks and their comments
php artisan optimize
```

## What Phase 26 contains: Intelligence & Investigation

- **The unit.** *Intelligence & Investigation* (IIU) joins the EC's units, following the old system's Intelligence &
  Investigation office. Its head is set in *Admin → Departments*; officers get the role *Intelligence officer*
  (`do intelligence`). No other role, auditors included, opens its cases.
- **Who sees a case** (`IntelAccess`): the EC, the lead officer and the people named on it; by marking, the head
  (restricted and confidential) and every intelligence officer (restricted). Secret cases are for the EC, the lead
  and those named only. Delegations and P.A. offices never open a case, and the member of staff a case is about
  never sees it (they cannot be given access or escalated to).
- **Information** (`intel_tips`): anyone gives it (*Staff → Give information*), with papers; the name can be kept
  from investigators. The head (or, with no head, the EC) opens a case from it or files it with a note. The giver
  sees only that it was dealt with.
- **Cases** (`intel_cases`, `KTIRS/IIU/INT/YYYY/NNNN`): kind, summary, subject (person, business, TIN or a member of
  staff), source, marking, risk, urgency, lead, target date (20 working days by default). Opened → under
  investigation (the lead starts) → for review (the lead sends with a note) → closed by the EC or head with an
  outcome and note, or returned; shelved and resumed; closed cases reopened. The head and the EC change details
  and the lead, and give or take away access (*may read* or *may add work*, with the reason).
- **Work on a case**: evidence (`EV-01`…) with a chain of custody (received, handed over, examined, returned,
  released, destroyed; the holder and status follow); field reports (`FR-01`…) accepted or returned; findings linked
  to evidence and decided; escalations to a member of staff (given read access; acknowledge, then record action)
  or, by the EC or head, to a body outside; notes and papers. Every step goes into the case history; each opening
  of the case is logged (once an hour per person) and shown to the head and EC.
- **Kept apart.** Intelligence papers are never read into search (`Attachment::UNREAD_OWNERS`); they download only
  through the case, for those who see it. Notices carry only the case number, never a title or details, and are not
  sent by text message. The case brief PDF carries the marking and records who printed it.
- **Where it shows.** *Intelligence* in the sidebar for officers, the EC and anyone named on a case (count:
  information waiting, cases for review, escalations to acknowledge); *Give information* for everyone; numbers only
  on the EC's and head's dashboards; *Intelligence → Report* for the EC and head.
- **Reminders.** `intel:reminders` (weekdays, 08:47): information not dealt with in 2 working days (to the head),
  cases past their target date (to the lead and head, at most weekly) and escalations not acknowledged in 5 working
  days. The three periods are in *Settings → Intelligence*.
- **Demo data:** DEMO-0078 (head), DEMO-0079 and DEMO-0080 (intelligence officers): information waiting with the
  name kept back, a confidential case under investigation with evidence and a field report to review, a restricted
  case for review, a closed case referred to Tax Audit, and a secret case the EC opened with an escalation to the EC.

### Upgrading an existing install to Phase 26

```bash
php artisan migrate                                          # information, cases, members, evidence, custody, reports, findings, escalations, history
php artisan db:seed --class=OrganisationSeeder --force        # adds the Intelligence & Investigation unit (IIU)
php artisan db:seed --class=RolesAndPermissionsSeeder --force # the Intelligence officer role
php artisan optimize
```

Then set the head of Intelligence & Investigation in *Admin → Departments* and give its officers the role.

## What Phase 27 contains: risks, working papers and confirmation of appointment

- **Risk register** (*Internal audit → Risk register*). Each risk has a number (`KTIRS/IAU/RSK/2026/0001`), a kind
  (strategic, operational, financial, compliance, fraud and integrity, ICT and information, reputation), the department
  or unit and the owner, likelihood and impact from 1 to 5 (score = likelihood × impact: critical 16–25, high 10–15,
  medium 5–9, low 1–4), the controls in place and how well they work, the mitigation with a target date, and the rating
  once the controls work. The heat map shows open risks by cell; click a cell to list them. A review records the new
  rating and sets the next review: every 6 months for low and medium, every 3 for high and critical (*Settings →
  Internal audit*). The owner (or the head of the department) records progress; Internal Audit closes and reopens.
  An audit lists the risks it covers; a finding can be tied to a risk. The report *Risk register* is a snapshot.
- **Working papers** on an internal audit (auditors only, never the audited unit) and on a tax audit case. Each paper
  (`WP-01`, `WP-02`, …) holds the objective, the work done, the results and exceptions, the conclusion and the papers.
  The preparer sends it for review; the lead auditor or a manager (never the preparer) marks it *Reviewed* or returns it
  with a note. By default an audit report cannot be issued, nor tax audit findings, while a paper is not reviewed
  (*Settings → Internal audit / Tax audit*). The trail shows only the paper's reference.
- **Confirmation of appointment** (*HR → Confirmation*). Officers in service whose first appointment is set, who have no
  date of confirmation and whose probation (24 months) ends within 60 days or has ended are listed as due. HR asks the
  officer's head for a report (10 working days): four factors scored 1–5, comments and a recommendation (confirm,
  extend probation, do not confirm). HR adds the record (appraisals, discipline, attendance) and recommends; the EC (or,
  by setting, the Director of Human Capital Management) decides. *Confirm* sets the date of confirmation on the staff
  record and the career history; *Extend* (6 months by default) starts the process again later; the letter is a PDF
  on the letterhead and appears under *My HR record*. The officer never sees the head's report. All periods and the
  approver are in *Settings → HR appraisal, promotion and ID cards*.
- **Reminders** run inside the existing jobs: `internal-audit:reminders` (risk reviews due on Mondays, mitigation past
  its target) and `hr:career-reminders` (confirmation reports due and overdue, HR's weekly list, decisions waiting).
- **Demo data:** seven risks (one closed, one review overdue), three IA papers and two tax papers at each stage, and
  five confirmations: report asked, with the approver, confirmed, extended, and due again after an extension.

### Upgrading an existing install to Phase 27

```bash
php artisan migrate     # risks, risk history, audit-risk links, working papers, confirmations and their history
php artisan optimize
```

Officers already confirmed before the e-Office should have their *date of confirmation* entered on the staff record;
until then they appear on HR's *due* list.

## What Phase 28 contains: indicators, research, forecasts, maintenance and versions

- **Key performance indicators** (*Planning → KPIs*). Planning officers set up each indicator (`KPI-001`): what is
  measured, the area, per cent, naira, number or days, baseline and target, whether higher or lower is better, how often
  it is read (monthly, quarterly, yearly) and from when, the unit answerable and, if wished, the officer who records it
  (else the head of the unit; Service-wide ones are read by Planning). After each period the reading is recorded
  (within 10 days); the target of the period is kept with it. Achievement shows green at 100% and above, amber from
  90%, red below (*Settings → Non-Tax Revenue and Planning*); Planning is told of a red reading. The page shows the
  last twelve readings against target, and the readings still to record.
- **Research** (*Planning → Research*). A planning officer proposes a project (`KTIRS/PRSD/RES/2026/0001`): kind,
  the unit it is for, objectives, method, scope, lead and team, dates and budget. The Director of PRS approves it (the
  EC for the Director's own, or for all by setting); the lead starts it and sends the findings, recommendations and the
  report; the approver accepts it (the EC, the EDs and the unit it was for are told) or returns it. The Director or the
  EC can cancel. Team members and the unit see the project; messages and papers stay on it.
- **Revenue forecasts** (*Planning → Revenue forecasts*). Start a forecast for a year with a method, assumptions and a
  growth rate: each active tax head starts from last year's collections in the accepted office returns (a year still
  running is taken to twelve months), with low and high cases 10% either side, rounded to the thousand. Officers change
  the figures while it is a draft or returned, then send it to the EC (or the Director, by setting). Approving it
  replaces any forecast approved earlier for that year. Through the year the page compares each head with the
  collections so far against the share of the year gone.
- **Maintenance** on every fixed asset (*Procurement*) and ICT asset (*ICT*): record a service, repair, inspection or
  other work with the date, who did it, the cost and papers; set how often it is serviced and the next service
  (worked out from the last service where not given). *Maintenance* lists services due within 14 days and late, and the
  recent work and its cost. Procurement officers record on fixed assets, ICT officers on ICT assets.
- **Document versions.** Each time a document is saved as a draft or sent, its text is kept as a version (saves by the
  same person within 15 minutes are one version). *See what changed* shows each version and compares any two word by
  word. A draft can be put back to an earlier version. When a document is returned to its author, *Revise it* changes
  the subject and text (and adds papers) with a note of what changed; the trail records it and the earlier text stays.
  Only the author and the composer see the draft versions.
- **Reminders** run inside the existing jobs: `planning:reminders` (readings on the day due and, on Mondays, while late;
  on Mondays research past its end, proposals, reports and forecasts waiting) and `procurement:reminders` and
  `ict:reminders` (on Mondays, services due and late).
- **Demo data:** six indicators with readings since January (two not in), five research projects at each stage, this
  year's forecast approved and next year's in draft, maintenance on two generators and the server-room UPS (one late,
  one due), and a memo returned, revised and sent again.

### Upgrading an existing install to Phase 28

```bash
php artisan migrate     # versions, maintenance, service schedule on assets, KPIs and readings, research, forecasts
php artisan optimize
```

New settings, with their defaults: days to record a reading (10), amber from (90%), who approves research (the
Director), who approves forecasts (the EC), forecast range (10%), and in Procurement the days' notice of a service (14).
Documents sent before the upgrade have no versions; the first revision keeps the text as first sent.

## What Phase 29 contains: bringing the old system's records across

`php artisan legacy:import` reads the old KTIRS-DAS database and brings its records into the e-Office. It only reads
the old database. Without `--commit` it is a **trial run**: everything is worked out inside a transaction that is
then undone, no file is copied, and the report says what would happen. Each row brought across is noted
(`legacy_links`), so the command can be run again, after fixing the structure map say, and only picks up what is
still missing.

| Old system | e-Office |
|---|---|
| Directorates, departments, units | **Matched, never created**: by code, by name and by the known KTIRS-DAS names (e.g. Human Resources → HCMD, Finance → FAD, ICT → ICTD). What does not match is listed; a map file places it. |
| Staff | Staff records (file number, else staff number), with posting, grade, status, pension and bank details, next of kin and emergency contact, photo (re-encoded). A file number already in the e-Office is linked, not copied or changed. Records without surname, first name or gender are listed for HR. |
| Users | Login accounts for those staff: login ID = file number, a new random password, must change it at first sign-in, open only if the person is in service. Old password hashes are never copied. HR manager, ICT officer and auditor roles are carried; the old administrator login is not. |
| Staff history | Staff history (promotion, training, discipline, commendation, status or note). |
| ID cards | ID cards with their numbers, dates and status (the newer card replaces the older). The old QR token is kept, so a card printed by the old system still checks at `/id_verify.php` once the e-Office takes the old web address. |
| Leave | Leave types matched by code or name (a missing one is added switched off); approved and completed leave becomes leave granted. Applications still waiting are listed: staff apply again. Balances are not carried. |
| Attendance | Attendance days (a day already in the e-Office is kept) and exceptions, closed, so nobody is asked to explain an old one again. |
| Directives, tasks | Directives with their assignments and responses, tasks with their comments; old numbers kept where free. |
| Memos, incoming letters | Closed documents with the old reference, the trail (each old step as a minute), copies and attachments; drafts are not carried. Work still moving in the old system is raised afresh in the e-Office. |

Everything else in the old system (audit logs, settings, permissions, taxpayers, legal, PR and so on) is listed at the
end as staying in the old system: keep it running read-only for reference, or keep its backup.

### Running it

1. Restore the old system's backup into its own database (e.g. `ktirs_das`) on the same server, and give the
   e-Office a database user that can **read** it.
2. Add to `.env` (then `php artisan config:clear`):
   ```
   LEGACY_DB_HOST=localhost
   LEGACY_DB_DATABASE=ktirs_das
   LEGACY_DB_USERNAME=...
   LEGACY_DB_PASSWORD=...
   ```
3. Trial run, with the old system's uploads folder for photos and attachments:
   ```bash
   php artisan legacy:import --files=/path/to/old/uploads
   ```
   Read the report. For any unit or department that did not match, write a map file (CSV) and run again with
   `--map=map.csv`:
   ```
   level,code,directorate,department
   unit,MDACL-RO,NTRD,
   department,RO-ROD,FOD,
   ```
   (`level` is `unit`, `department` or blank for either; `directorate` is the e-Office abbreviation; `department` is
   optional, the e-Office department's name.)
4. When the report is right, keep it: `php artisan legacy:import --files=/path/to/old/uploads --map=map.csv --commit`.
   Add `--passwords` to have the new logins' temporary passwords written to
   `storage/app/private/legacy-import/first-sign-in-….csv` for handing out (delete the file afterwards); without it
   ICT issues each person a temporary password from *Admin → Users*.
5. `--only=staff,logins,…` runs some sections only; `--by=STAFF-ID` records the import against that administrator
   (default: the first Super Admin); `--details` lists every note.
6. When done, remove the `LEGACY_DB_*` lines from `.env`.

### Upgrading an existing install to Phase 29

```bash
php artisan migrate     # legacy_links
php artisan optimize
```

## What Phase 30 contains: fingerprint clocks at the gate

Clocking in from the dashboard proves only that someone signed in, not that they came to the office. From Phase 30
staff clock in and out with their thumb on a ZKTeco fingerprint clock at the gate of headquarters and of each area
office. Fingerprints stay on the clock; the e-Office receives only the officer's ID and the time.

| | |
|---|---|
| How clock-ins arrive | The clock sends each clock-in to `https://<e-Office address>/iclock/…` within seconds (ZKTeco's ADMS "push" protocol, set on the clock as the *cloud server*). A clock without internet: HR exports its attendance to a USB stick and uploads the file (*attlog .dat*, or a CSV with a heading row) under *Attendance → Fingerprint clocks*. A clock-in sent twice is kept once. |
| Approving a clock | A clock that calls for the first time is listed as *Waiting for approval*; nothing it sends is accepted until ICT or HR check its serial number, name it, choose its office and approve it (the clock keeps its records and sends them again). A clock can also be registered by hand, held to its office's internet addresses (*Only from these addresses*), or switched off. At most 20 new clocks wait at a time. |
| Matching officers | Each officer is enrolled on the clock under their **file number**, or, where the clock takes figures only, a **device ID** HR gives them on that page (shown on their HR record). Clock-ins under an ID nobody has are listed (*Clock-ins nobody owns*); giving the ID to an officer brings them onto their days. |
| The day | The first touch of the day is the time in; the last, if ten or more minutes later, the time out. Lateness and leaving early are worked out as before, and an absence or a late arrival that the clock disproves (a USB file uploaded the next day, say) is closed on its own. A day HR recorded by hand is not changed. The registers show *Fingerprint: <clock>*. |
| Changeover | *Settings → Attendance → How staff clock in*: **Fingerprint clocks and the dashboard** (default, while clocks are bought and staff enrolled) or **Fingerprint clocks only, where the office has one**: then an officer whose office (or headquarters) has a clock in use can no longer clock in from the dashboard; offices still without a clock keep the button. Official duty outside the office is asked for as before. |
| Reminders | `attendance:reminders` (weekdays, 09:10) also tells ICT managers and the attendance managers of clocks waiting for approval and of a clock not heard from for over two hours (once a day). |
| Who | *Attendance → Fingerprint clocks*: HR (attendance managers), ICT managers and officers, Super Admins. |

Setting up a clock and the network (HTTPS, the office's address) are in DEPLOY.md, *Fingerprint clocks*.

### Upgrading an existing install to Phase 30

```bash
php artisan migrate     # attendance_devices, attendance_punches, staff_records.attendance_pin
php artisan optimize
```

Then set up each clock (DEPLOY.md, *Fingerprint clocks*) and, when every office's clock is in use and staff are
enrolled, choose *Fingerprint clocks only* in *Settings → Attendance*.

## What Phase 31 contains: the public landing page

The e-Office address now opens a public landing page, as the earlier KTIRS-DAS portal did, instead of going
straight to the sign-in page. It shows:

| Section | What it holds, and where it is set |
|---|---|
| Header and banner | The State Government logo (if uploaded) and the Service's logo, the Service's name, a heading, a line under it and a short introduction, with *Staff access* (or *My dashboard* for someone signed in). *Settings → Landing page*; pictures under *Settings → Pictures for the landing and sign-in pages*. |
| Go directly to | Shortcuts to the main portals. *Admin → Landing page: online services* (tick *In the "Go directly to" bar*). |
| About | *Settings → Landing page → About the Service* (blank: a sentence built from the Service's name), and a panel counting the departments in each directorate. |
| Leadership | The Governor, the Executive Chairman (with the Chairman's message) and one Executive Director for each active directorate, each with a photo, name, position and short profile. Only those marked *Show on the landing page* appear; without a photo the initials are shown. *Admin → Landing page: leadership*. Photos are stored privately and served only while published. |
| Directorates, departments and units | Read from the structure under *Admin → Directorates / Departments / Units & Area Offices*, with the area revenue offices. Can be hidden (*Settings → Landing page*). |
| The e-Office | What the e-Office does, for visitors (fixed text). |
| Online services | The Service's portals (Revenue, ITAS, E-Filing, CMR, VCentral, VCentral Self Service, Tax Verification), each with *Open service*. Added, changed, reordered or hidden under *Admin → Landing page: online services*. |
| Tax assistance | Answers common questions (TIN, annual returns, payments, tax clearance, verification, vehicles, ITAS, CMR, registration) and links to the right portal. It runs in the visitor's browser from a fixed list: nothing typed is sent to the server or saved, and it never answers questions about a taxpayer's own case. The portal each answer links to is the online service chosen for it under *Tax assistance uses it for*. Can be turned off. |
| Security, contact, footer | How the e-Office protects records; the address, email, phone and office hours (*Settings → Organisation* and *Landing page*); a Staff login card; quick links and the portals ticked *In the footer*. |

To keep the old behaviour, set *Settings → Landing page → Public landing page* to *Go straight to the sign-in page*.
The page keeps the strict content security policy: its script is bundled (`resources/js/landing.js`), and the
portals open in a new tab.

Settings brought across from the old system: **State Government** (shown on the landing page, the sign-in page and
the footer of every screen), **Wrong passwords allowed before sign-in is paused** and **Minutes sign-in stays
paused** (both were fixed in `config/eoffice.php`), **Shortest password** (8 to 32 characters; still with upper and
lower case and a number), and pictures for the **State Government logo**, the **landing page banner** and the
**sign-in page** (the sign-in page shows its photo behind the green panel, and a link back to the home page).

**Broadcast a notice** (*Admin → Broadcast a notice*, for Super Admins): a heading and a message sent to the
notifications of every active member of staff, or of one directorate, one department or one rank, and by email to
those who asked for email. Each notice is listed with who sent it, to whom and how many it reached, and recorded in
the audit log.

Not brought across, because the e-Office already does it another way: the old per-module reference prefixes (one
*Reference format* with `{TYPE}`), the list of positions (ranks and designations on each account), the ID card QR
switches (every card carries its QR code) and the old attendance and ID card settings (*Settings → Attendance* and
*ID card design*).

### Upgrading an existing install to Phase 31

```bash
php artisan migrate     # leadership_profiles, online_services (with the Service's 8 portals), broadcasts
php artisan optimize
```

Then enter the leadership under *Admin → Landing page: leadership*, check the portals under *Admin → Landing page:
online services*, and upload the pictures under *Settings*.

## What Phase 32 contains: install the e-Office as an app

Staff can install the e-Office on a phone, tablet or computer. It then opens from its own icon (the KTIRS logo,
named *e-Office*) in its own window, without the browser's address bar, like any other app. It is still the same
website: it signs in, needs the server, and every action is recorded as before.

| Device | How to install |
|---|---|
| Android phone (Chrome) | Open the e-Office, then *Install the e-Office app* (sign-in page, the menu under your name, or the bottom of the sidebar), or Chrome's menu → *Install app*. |
| Windows or Mac computer (Chrome or Edge) | *Install the e-Office app* as above, or the install icon at the right of the address bar. |
| iPhone or iPad (Safari) | *Share* → *Add to Home Screen*. The sign-in page says so on these devices. |

Long-pressing (or right-clicking) the icon offers *Inbox*, *New document* and *My attendance*.

How it is made:

| Part | What it does |
|---|---|
| `/manifest.webmanifest` (`AppManifestController`) | The app's name (*Settings → Organisation → Short name* + "e-Office"), icons, colours, start page (the dashboard) and shortcuts. Served without a session cookie. |
| `public/icons/` | The app icons, made from `public/images/ktirs-logo.png`: 192 and 512 pixels, "maskable" versions for Android's round and square shapes, and the 180-pixel iPhone icon. Replace these files (same names and sizes) to change the icon. |
| `public/sw.js` | The service worker. **It never stores pages**: every page comes fresh from the server, so no memo, letter or record is kept on the device and signing out leaves nothing behind. It keeps only the built styles and scripts, the icons and the offline page. Change `VERSION` in it when it or the offline page changes. |
| `public/offline.html` | Shown, instead of the browser's error, when the server cannot be reached. |
| `resources/js/install-app.js` | Registers the service worker and shows the *Install the e-Office app* buttons only when the browser offers installation (hidden once installed); on an iPhone or iPad it shows the *Add to Home Screen* note instead. |

**It needs `https://`.** Browsers offer installation only on a secure address (or `localhost` on the PC). On the
server, the e-Office must open on `https://` with a valid certificate (DEPLOY.md, section 6).

### Upgrading an existing install to Phase 32

Nothing to migrate: copy the files and run `php artisan optimize`. Make sure the site opens on `https://`.

## Scheduler (cron)

The queue and the daily reminders run from one cron entry (no long-running worker needed):

```
* * * * * cd /path/to/ktirs-eoffice && php artisan schedule:run >> /dev/null 2>&1
```

Locally, `php artisan schedule:work` does the same. Scheduled jobs: the queue (every minute), overdue reminders
(daily), `hr:apply-postings` (daily, 00:15: postings that take effect today) and `hr:retirement-reminders`
(monthly, on the 1st at 08:00) `files:overdue-reminders` (weekdays, 07:40) `revenue:late-reminders` (weekdays, 07:50: offices whose
monthly collection return is past its due date) and `taxaudit:reminders` (weekdays, 07:55: audit responses and
records overdue, enforcement follow-ups due) and `roadtax:reminders` (weekdays, 08:05: banking differences not explained, offices low on plates) and
`taxadmin:reminders` (weekdays, 08:10: TCCs and objections due, collections not matched, refunds to pay) and
`taxpayerservice:reminders` (weekdays, 08:15: service desk cases due or overdue, registrations overdue) and
`ict:reminders` (weekdays, 08:20: help desk requests due, overdue or not assigned, licences expiring, fixes not
confirmed closed) and `transport:reminders` (weekdays, 08:25: requests to approve or allocate, trips late back,
vehicle papers, services and drivers' licences due) and `legal:reminders` (weekdays, 08:30: sittings coming and not
recorded, advice due, referrals waiting, agreements ending) and `meetings:reminders` (weekdays, 07:45: meetings tomorrow,
action points due and overdue, proposals waiting, minutes late or waiting for the chair) and `correspondence:reminders` (weekdays, 07:35:
replies due and overdue, replies awaited past their date) and `diary:programme` (weekdays, 07:10: the day's programme
for each office, engagements for those invited, appointment requests waiting) and `travel:reminders` (weekdays, 08:35: travel to recommend or approve, advances to pay,
retirements to check, due and overdue) and `internal-audit:reminders` (weekdays, 08:40: audit query replies and finding
responses due and overdue, actions to verify, vouchers waiting for the check, audits running late) and `procurement:reminders` (weekdays, 08:45: requests waiting for a
decision or the needs check, orders late or to pay, disposals waiting) and `discipline:reminders` (weekdays, 08:50: replies due and overdue, hearings, cases waiting for the next step, unappealed decisions closed) and `training:reminders` (weekdays, 08:55: requests and nominations waiting, training starting, reports back due, attendance to record) and `hr:career-reminders` (weekdays, 08:58: appraisal forms due, waiting or to settle, unsigned forms completed as seen, a promotion list with the EC, ID cards to print, collect or renew). `records:reminders` (Mondays, 09:12: files due under the retention rules, approved disposal lists still to carry out, lists waiting for the EC) and `pr:reminders` (weekdays, 09:02: requests not taken up, releases to approve, calendar items not recorded, coverage needing a response, campaign reports due) and `security:reminders` (weekdays, 08:17: property not back on gate passes, incidents not assigned; with `--keys` at 18:40, keys not returned) and `ntr:reminders` (weekdays, 09:06: follow-ups due, returns to check, MDAs behind) and `planning:reminders` (weekdays, 09:08: quarterly progress reports, requests for data due, data waiting for approval, a plan waiting for the EC, indicator readings due and late, research and forecasts waiting) and `revenue:remittance-reminders` (weekdays, 07:54: months not fully paid into the State account or without a schedule sent) and `attendance:reminders` (weekdays, 09:10: explanations due, explanations to decide, outside duty to confirm, fingerprint clocks waiting for approval or silent) and `directives:reminders` (weekdays, 08:52: directive parts and tasks overdue or due, work reported done waiting for the issuer) and `intel:reminders` (weekdays, 08:47: information waiting, cases past their target date, escalations not acknowledged); `attendance:close-day` (weekdays, 17:35) closes each working day (absences, leave, outside duty, missing clock-outs). The text of attachments is read by a second queue worker of its own, so emails never wait behind a long scan. `eoffice:backup` runs nightly at 01:30 (and within a minute of
*Back up now*), and a heartbeat every minute lets *Admin → System health* show whether the cron entry is running.

## Code map

```
app/Enums/Rank.php                     ranks and their order
app/Support/Roles.php                  role and permission names
app/Support/Password.php               password policy + temporary password generator
app/Models/{User,Directorate,Department,Delegation,Setting}.php
app/Http/Middleware/                   account-active check, forced password change, security headers
app/Http/Requests/Auth/LoginRequest.php  email/staff-ID sign-in and lockout
app/Http/Controllers/Admin/            users, staff without accounts, directorates, departments, delegations, settings, audit log
app/Listeners/LogAuthenticationEvents.php
config/eoffice.php                     defaults (most editable in Admin → Settings)
database/seeders/                      roles, the KTIRS structure (OrganisationSeeder), Super Admin, DEMO users and sample documents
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
app/Models/{StaffRecord,Posting,LeaveType,LeaveRecord,...}.php   HR data; StaffRecord::syncToUser() keeps the login in step
app/Policies/StaffRecordPolicy.php     who may see, see personal details of, and change a staff record
app/Services/Hr/{PostingService,LeaveService,Handover,AccountProvisioner,AttendanceService}.php
app/Services/Work/{DirectiveService,TaskService}.php   directives, parts, review; tasks (personal and given)
app/Support/DirectiveAccess.php                     who directs whom, who sees what
app/Services/Intel/IntelService.php                intelligence: information, cases, evidence, custody, reports, findings, escalations
app/Support/IntelAccess.php                         who sees an intelligence case (marking, named people, never by delegation)
app/Http/Controllers/Hr/               roll, record tabs, import, postings, leave, leave types, overview and reports
app/Console/Commands/{ApplyPostings,RetirementReminders}.php
app/Models/Dispatch.php, app/Enums/{DeliveryMethod,DispatchStatus}.php   dispatch register
app/Services/Registry/RegistryService.php   logging incoming letters; dispatch request, record, confirm
app/Support/ScanBundler.php            photographed pages → one PDF
app/Http/Controllers/Registry/         incoming register and slip; dispatch register
app/Policies/DispatchPolicy.php, app/Mail/LetterDispatched.php
app/Models/{OfficeFile,FileItem,FileRequest,FileMovement}.php   file registry (table "files")
app/Support/FileAccess.php             who may read or see a file (PHP and SQL, kept in step)
app/Support/Office.php                 the EC's and EDs' offices: which office a letter belongs to, its P.A.s
app/Services/Files/FileService.php     opening files, folios, requests, issue/return, custodian
app/Http/Controllers/Files/            register, file page, papers, requests; filing a document
app/Console/Commands/FileOverdueReminders.php
app/Services/Circulars/CircularService.php   audience, publishing, reads, acknowledgments, reminders, withdrawal
app/Http/Controllers/Circulars/        circulars list, compose, tracking, PDF, readers export
app/Services/Reports/ReportService.php       the four management reports
app/Support/ReportScope.php            which departments a person's reports cover
app/Models/ExecutiveDirectorate.php    KTIRS Directorates (ED-led); Directorate = Department, Department = unit/office/desk
app/Services/Organisation/StructureImporter.php   structure CSV import and export
app/Http/Controllers/OrganisationController.php   the organisation chart
app/Http/Controllers/Admin/{ExecutiveDirectorate,StructureImport}Controller.php
app/Http/Controllers/Reports/          report screens and CSV/PDF export
app/Http/Controllers/Concerns/ExportsReports.php   CSV and PDF export of any report
app/Models/{Store,StockItem,StockLevel,StockVoucher,StockVoucherLine,StockMovement}.php   stores
app/Enums/{StockCategory,StockVoucherKind,StockVoucherStatus,AdjustmentReason,StoreRequisitionStatus}.php
app/Services/Stores/StoreService.php   posting vouchers, average cost, issues against requisitions, approvals
app/Services/Stores/StoreReportService.php   the six stores reports
app/Http/Controllers/Stores/           stores, items, requisitions to issue, vouchers, counts, reports and bin cards
app/Models/{TaxHead,RevenueCentre,RevenueTarget,RevenueReturn,RevenueReturnLine,RevenueReturnStep}.php   revenue
app/Enums/{TaxCategory,ReturnStatus}.php
app/Support/RevenueAccess.php          which offices a person sees
app/Services/Revenue/ReturnService.php preparing, submitting, verifying, querying and accepting returns; late reminders
app/Services/Revenue/RevenueReportService.php   the revenue reports (returns, targets, receipts, MDAs, bank reconciliation)
app/Http/Controllers/Revenue/          returns board and returns, targets and import, reports, tax heads and offices
app/Console/Commands/RevenueLateReminders.php
app/Models/{BudgetLine,BudgetAllocation,BudgetAdjustment,Payment}.php   finance
app/Enums/{BudgetCategory,BudgetAdjustmentKind,PaymentStatus,PaymentMethod}.php
app/Support/FinanceAccess.php          which departments' budget and payments a person sees
app/Services/Finance/BudgetService.php budget figures (revised, committed, paid, available), changes, the voucher check
app/Services/Finance/PaymentService.php   the payments queue, recording, reversing, closing
app/Services/Finance/FinanceReportService.php   the six finance reports
app/Http/Controllers/Finance/          payments, budget and import, reports
app/Models/{AuditPlan,AuditCase,AuditCaseEvent,AuditCaseDocument,AuditFinding,AuditCollection}.php   tax audit
app/Models/{EnforcementCase,EnforcementStep,EmployerReturn}.php   enforcement and employers' returns
app/Enums/{AuditStatus,AuditOutcome,AuditType,AuditPlanStatus,TaxpayerType,Enforcement*}.php
app/Support/TaxAuditAccess.php         who manages, audits, sees and works on which cases (Legal sees only what is referred)
app/Services/TaxAudit/AuditService.php plans and every step of an audit case
app/Services/TaxAudit/EnforcementService.php   compliance visits, enforcement steps, resolution
app/Services/TaxAudit/TaxAuditLetters.php      audit notice, findings letter, demand notice, employer reminders (PDF)
app/Services/TaxAudit/TaxAuditReportService.php   the six tax audit reports
app/Http/Controllers/TaxAudit/         cases, plans, enforcement, employers' returns, reports
app/Console/Commands/TaxAuditReminders.php
app/Models/{Vehicle,RoadPaper,Plate,PlateBatch,OffenceTicket,RoadFee,RoadAgent,AgentCommission,RoadLodgement,RoadTaxDay}.php   road taxes
app/Models/Concerns/StoresPlainDates.php   date columns stored as Y-m-d (so they compare and group by day)
app/Enums/{VehicleType,VehicleStatus,RoadPaperKind,PlateCategory,PlateStatus,RoadOffence,OffenceStatus,CommissionStatus}.php
app/Support/RoadTaxAccess.php          who manages, works at and sees which offices
app/Services/RoadTax/RoadTaxService.php   registration, papers, cancellations, offences
app/Services/RoadTax/PlateService.php  plate deliveries, sending to offices, write-offs, stock summary
app/Services/RoadTax/CollectionService.php   daily collections against banking, explanations, agents' commission
app/Services/RoadTax/RoadTaxReportService.php   the six road taxes reports
app/Http/Controllers/RoadTax/          vehicles, papers and imports, plates, collections, offences, agents, fees, reports
app/Console/Commands/RoadTaxReminders.php
app/Models/{Taxpayer,Assessment,TaxCollection,BankStatement,BankLine,TccApplication,TccYear,TccAdjustment,TccMinute,Objection,Refund}.php   tax administration
app/Enums/{AssessmentKind,AssessmentStatus,BankLineStatus,TccStatus,ObjectionStatus,RefundStatus}.php
app/Support/Concerns/OfficeScopedAccess.php   office-based access shared by road taxes and tax administration
app/Support/TaxAdminAccess.php         who manages, works at and sees which offices
app/Services/TaxAdmin/AssessmentService.php   taxpayers, assessments, linking receipts, objections and revisions
app/Services/TaxAdmin/ReconciliationService.php   receipt and statement imports, matching, not revenue
app/Services/TaxAdmin/{TccService,RefundService}.php   TCC application files; refund claims
app/Services/TaxAdmin/TaxAdminPdf.php  notice of assessment and certificate (PDF)
app/Services/TaxAdmin/TaxAdminReportService.php   the four tax administration reports
app/Http/Controllers/TaxAdmin/         taxpayers, assessments, objections, TCCs, refunds, reports
app/Http/Controllers/Revenue/{CollectionController,BankController}.php   receipts and bank reconciliation
app/Console/Commands/TaxAdminReminders.php
app/Models/{ServiceCase,ServiceCaseNote,TinRegistration,OutreachEvent}.php   taxpayer service
app/Enums/{ServiceChannel,ServiceCategory,CaseStatus,RegistrationStatus,OutreachKind}.php
app/Support/TaxpayerServiceAccess.php  the desk at headquarters, area front desks, referred cases
app/Support/WorkingDays.php            also deadlines counted in working days (add)
app/Services/TaxpayerServices/CaseService.php   opening, assigning and referring, notes, resolving, closing with a rating, reopening
app/Services/TaxpayerServices/RegistrationService.php   registration records: checks, query, papers, the TIN from TMS and the new taxpayer
app/Services/TaxpayerServices/TaxpayerServicePdf.php   acknowledgment slips and the TIN notification (PDF)
app/Services/TaxpayerServices/TaxpayerServiceReportService.php   the four taxpayer service reports
app/Http/Controllers/TaxpayerServices/ service desk, registration records (TMS), outreach, reports
app/Console/Commands/TaxpayerServiceReminders.php
app/Models/{IctAsset,IctAssetMovement,IctTicket,IctTicketComment,IctLicence,IctLicenceRenewal}.php   ICT
app/Enums/{AssetCategory,AssetStatus,DisposalMethod,TicketCategory,TicketPriority,TicketStatus,LicenceKind}.php
app/Support/IctAccess.php              ICT staff, auditors, heads of department and unit, everyone's own
app/Services/Ict/TicketService.php     raising, assigning and taking, comments, hold, priority, resolving, confirming, reopening, closing by itself
app/Services/Ict/AssetService.php      registering, issuing, moving, store, repair, faulty, disposal, with the history
app/Services/Ict/LicenceService.php    licences, renewals, not renewed
app/Services/Ict/IctPdf.php            the equipment handover form (PDF)
app/Services/Ict/IctReportService.php  the four ICT reports
app/Http/Controllers/Ict/              help desk, equipment, licences, reports
app/Console/Commands/IctReminders.php
app/Models/{FleetVehicle,FleetVehicleEvent,FleetDriver,TripRequest,FleetFuel,FleetJob}.php   Transport
app/Enums/{FleetKind,FleetStatus,FuelType,FleetDisposal,MaintenanceKind,TripStatus}.php
app/Support/TransportAccess.php        who approves a request, transport staff, auditors, heads, drivers, everyone's own
app/Support/ExpiryState.php            expired, expiring or current (vehicle papers, drivers' licences)
app/Services/Transport/TripService.php     requests, approval, allocation with the clash and papers checks, closing, cancelling
app/Services/Transport/FleetService.php    vehicles, attachment, papers, grounding, odometer, disposal, drivers
app/Services/Transport/WorkshopService.php fuel (with km per litre) and maintenance jobs
app/Services/Transport/TransportPdf.php    the trip authority (PDF)
app/Services/Transport/TransportReportService.php   the five transport reports
app/Http/Controllers/Transport/        requests, fleet, drivers, fuel, maintenance, reports
app/Console/Commands/TransportReminders.php
app/Models/{LegalMatter,LegalHearing,LegalMatterEvent,LegalAdviceRequest,LegalAdviceComment,LegalAgreement,LegalAgreementEvent}.php   Legal
app/Enums/{LegalMatterKind,MatterStatus,MatterOutcome,AdviceKind,AdviceStatus,AgreementKind}.php
app/Support/LegalAccess.php            managers, officers, who sees which matter, request and agreement (privileged)
app/Services/Legal/MatterService.php   matters: filing, the diary, sittings, judgment, appeal, recovery, closing; tells Tax Audit
app/Services/Legal/AdviceService.php   requests for advice, deadlines, messages and internal notes, answers
app/Services/Legal/AgreementService.php    the agreements register, renewals, termination
app/Services/Legal/LegalPdf.php        the signed advice (PDF)
app/Services/Legal/LegalReportService.php  the five legal reports
app/Http/Controllers/Legal/            advice, matters and referrals, agreements, reports
app/Console/Commands/LegalReminders.php
app/Models/{Committee,Meeting,MeetingAttendee,AgendaItem,MeetingAction,MeetingActionUpdate}.php   Meetings
app/Enums/MeetingStatus.php
app/Support/MeetingAccess.php          who sees which committee, meeting and action point; who runs and who chairs
app/Services/Meetings/MeetingService.php   committees, calling, agenda and proposals, minutes, approval and filing, action points
app/Services/Meetings/MeetingPdf.php   the notice and agenda, the minutes (PDF)
app/Services/Meetings/MeetingReportService.php   the three meetings reports
app/Http/Controllers/Meetings/         committees, meetings, action points, reports
app/Console/Commands/MeetingReminders.php
app/Models/{ReplyTracker,ReplyTrackerEvent}.php   Correspondence: replies owed and awaited, and their follow-up
app/Support/CorrespondenceAccess.php   which office a letter belongs to; who runs, sees and acts on a reply
app/Services/Correspondence/CorrespondenceService.php   follow up, chase, due date, reassign, link, close, reopen; answered on dispatch and on logging
app/Services/Correspondence/ReplyReportService.php   the three correspondence reports
app/Http/Controllers/Correspondence/   the lists, the actions on a letter's page, reports
resources/views/correspondence/partials/panel.blade.php   the reply panel on a letter's page
app/Console/Commands/CorrespondenceReminders.php
app/Models/{DiaryEntry,AppointmentRequest,Visitor}.php   Diary: engagements, requests for appointments, the visitors register
app/Support/DiaryAccess.php            who keeps and sees each office's diary
app/Services/Diary/DiaryService.php    book, move, cancel (clashes, those invited told), requests, visitors; the week with committee meetings
app/Services/Diary/{DiaryPdf,DiaryReportService}.php   the day's programme (PDF), the three diary reports
app/Http/Controllers/Diary/            the week, engagements, requests, visitors, Registry's front desk, reports
app/Console/Commands/DiaryProgramme.php
app/Models/{TravelRequest,TravelEvent,TravelRate}.php   Travel: requests and their imprest, history, allowance rates
app/Models/{TravelDayBand,TravelReason}.php   day trips: share of the night rate by kilometres; reasons for travel
app/Support/TravelAccess.php           who recommends and approves, who pays and accepts, who sees which travel
app/Services/Travel/TravelService.php  ask (allowance from the rates), recommend, approve, reject, cancel, advance, retire, query, settle; the diary
app/Services/Travel/{TravelPdf,TravelReportService}.php   approval to travel and retirement statement (PDF), the three travel reports
app/Http/Controllers/Travel/           requests, rates, day trip rules, reports
app/Console/Commands/TravelReminders.php
app/Models/{AuditProgramme,AuditEngagement,AuditQuery,InternalAuditFinding,VoucherAuditCheck,InternalAuditEvent}.php   Internal Audit
app/Support/InternalAuditAccess.php    who manages, audits and sees which audits, queries and findings; who replies and responds
app/Services/InternalAudit/            programme and audits, queries, findings and follow-up, voucher checks, PDFs, reports
app/Http/Controllers/InternalAudit/    programmes, audits, queries, findings, voucher checks, reports
app/Console/Commands/InternalAuditReminders.php
app/Models/{Supplier,PurchaseRequest,Quotation,PurchaseOrder,PurchaseDelivery,FixedAsset,ProcurementEvent}.php   Procurement and assets
app/Support/ProcurementAccess.php      who manages and sees what; who recommends and approves at which sum
app/Services/Procurement/              requests and awards, orders and deliveries (into Stores), suppliers, assets, LPO PDF, reports
app/Http/Controllers/Procurement/      requests, orders, suppliers, fixed assets, reports
app/Console/Commands/ProcurementReminders.php
app/Models/{DisciplinaryCase,DisciplineEvent,TrainingPlan,TrainingProgramme,TrainingNomination,TrainingEvent}.php   discipline and training
app/Support/{HrAccess,DisciplineAccess,TrainingAccess}.php   the HR department and heads over an officer; who sees and does what in a case or a nomination
app/Services/Hr/{DisciplineService,DisciplinePdf,TrainingService,HrCasesReportService}.php   cases, letters, the training plan and places, reports
app/Http/Controllers/Hr/{DisciplineController,TrainingController,HrCasesReportController}.php
app/Console/Commands/{DisciplineReminders,TrainingReminders}.php
app/Models/{AppraisalCycle,Appraisal,PromotionExercise,PromotionCandidate,IdCard,HrEvent}.php   appraisal, promotion, ID cards and their trail
app/Support/{AppraisalAccess,IdCardAccess}.php   who fills in, reports, countersigns, settles; who manages cards
app/Services/Hr/{AppraisalService,PromotionService,IdCardService}.php   the appraisal steps, the promotion exercise, card requests to hand-over
app/Services/Hr/{AppraisalPdf,PromotionLetterPdf,IdCardPdf,HrCareerReportService}.php   the form, the letter, the cards, reports
app/Services/Hr/IdCardDesign.php + resources/views/pdf/partials/id-card-*.blade.php   the portrait ID card (PDF and preview), Phase 23
app/Support/Breadcrumbs.php   the trail above each page title, from the route name
app/Http/Controllers/Hr/{AppraisalController,PromotionController,IdCardController,HrCareerReportController}.php
app/Http/Controllers/IdCardVerifyController.php   the public page a card's QR code opens
app/Console/Commands/CareerReminders.php
app/Support/{Letterhead,AmountInWords}.php   the official papers' head and band; sums in words for vouchers
resources/views/pdf/{letter,memo,voucher}.blade.php   letter paper, internal memo, KTT 44 payment voucher
app/Models/{LetterTemplate,RetentionRule,Disposal,DispatchEmail}.php   templates, retention rules, disposal lists, the email log
app/Services/Records/{TemplateService,TextExtractor,GlobalSearch,RetentionService}.php   filling templates, reading attachments (PDF, Word, OCR), one search, retention and disposal
app/Services/Registry/DispatchMailer.php   emailing a dispatched letter with copies and enclosures
app/Http/Controllers/Records/{SearchController,TemplateController,RetentionController,DisposalController}.php
app/Console/Commands/{RecordsReminders,ReadAttachments}.php   records:reminders, records:read-attachments
app/Support/TwoFactor.php              two-step sign-in: secrets, QR code, codes without replay, recovery codes
app/Http/Controllers/TwoFactorController.php, Auth/TwoFactorChallengeController.php   set-up and the code at sign-in
app/Http/Middleware/RequireTwoFactor.php   sends those who must use it to the set-up page
app/Support/UserSessions.php           signs a user out of their other sessions
app/Services/System/{BackupService,RestoreService,SystemHealth}.php   backups, restore, health checks
app/Console/Commands/{BackupRun,BackupRestore,SystemCheck}.php   eoffice:backup, eoffice:restore, eoffice:check
app/Http/Controllers/Admin/SystemController.php   Admin → Backups and System health
resources/views/layouts/app.blade.php  sidebar layout
tests/                                 feature and unit tests
app/Models/{PressRelease,PrRequest,PrCampaign,PrCalendarItem,MediaCoverage,UnitEvent}.php   Public Relations
app/Models/{GateEntry,GatePass,SecurityIncident,SecurityKey,KeyIssue}.php   Security
app/Support/{PrAccess,SecurityAccess}.php   who sees and decides what in PR and Security
app/Services/PublicRelations/{PrService,PrPdf,PrReportService}.php
app/Services/Security/{SecurityService,SecurityPdf,SecurityReportService}.php
app/Services/Concerns/KeepsUnitTrail.php   the trail, comments and notices shared by both units
app/Http/Controllers/{PublicRelations,Security}/
app/Console/Commands/{PrReminders,SecurityReminders}.php
app/Models/{NtrMda,NtrReturn,NtrFollowUp}.php   Non-Tax Revenue
app/Models/{AnnualPlan,PlanActivity,PlanUpdate,DataRequest}.php   Planning
app/Support/{NtrAccess,PlanningAccess}.php   who sees and decides what
app/Services/NonTaxRevenue/{NtrService,NtrReportService}.php
app/Services/Planning/{PlanningService,FiguresService,UnitPdf,PlanningReportService}.php   FiguresService builds the EC's page
app/Http/Controllers/{NonTaxRevenue,Planning}/
app/Console/Commands/{NtrReminders,PlanningReminders}.php
app/Models/{StateRemittance,RemittanceSchedule,SmsMessage}.php   Phase 22
app/Support/RemittanceAccess.php   Revenue Accounting, the certifier
app/Services/Revenue/{RemittanceService,RemittancePdf}.php
app/Services/Sms/SmsSender.php, app/Notifications/Channels/SmsChannel.php   text messages (log or HTTP gateway)
app/Console/Commands/RemittanceReminders.php
resources/js/components.js   all page behaviour (Alpine CSP build); no inline scripts in views
```
