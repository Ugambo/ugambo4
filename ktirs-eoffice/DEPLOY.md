# Deploying the KTIRS e-Office

This guide is for the ICT staff who install and run the e-Office on the Service's cPanel hosting.
It assumes a cPanel account with **Terminal** (or SSH) access. Every command is run from the
e-Office folder unless it says otherwise.

Contents: [What the server needs](#1-what-the-server-needs) ·
[Install](#2-install) ·
[Settings (.env)](#3-settings-env) ·
[Database and first admin](#4-database-and-the-first-administrator) ·
[Cron](#5-the-cron-entry) ·
[HTTPS and email](#6-https-and-email) ·
[First sign-in and set-up](#7-first-sign-in-and-set-up) ·
[Two-step sign-in](#8-two-step-sign-in) ·
[Backups and restoring](#9-backups-and-restoring) ·
[Go-live checklist](#10-go-live-checklist) ·
[Updating](#11-updating-to-a-new-version) ·
[Troubleshooting](#12-troubleshooting)

---

## 1. What the server needs

| | |
|---|---|
| PHP | **8.2 or later** (8.3 recommended). In cPanel: *Select PHP Version* (or *MultiPHP Manager*). |
| PHP extensions | `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `dom`, `intl`, `pdo_mysql` (also `ctype`, `tokenizer`, `xml`, `curl`, `bcmath`, normally on already). Turn them on under *Select PHP Version → Extensions*. |
| PHP limits | `memory_limit` 256M, `upload_max_filesize` and `post_max_size` 25M (scans and attachments), `max_execution_time` 60. Set them under *Select PHP Version → Options* or *MultiPHP INI Editor*. |
| Database | MySQL 8 or MariaDB 10.4+, utf8mb4. |
| Disk | At least 5 GB free to start. Scans, attachments and backups grow over time: about twice the size of the stored files is needed while a backup is made. |
| SSL certificate | Required. cPanel's free *AutoSSL* (Let's Encrypt) is enough. |
| Cron | One entry, every minute (section 5). |
| Composer | Usually available in cPanel's Terminal as `composer`. If not, see "No Composer on the server" in section 12. |
| Reading scans (optional) | `poppler-utils` (pdftotext, pdftoppm) and `tesseract-ocr` let the e-Office read the text of PDFs and scanned pages so they can be searched. See "Reading scans" below. |

Node.js is **not** needed on the server: the styling is already built in `public/build`.

### Reading scans (optional)

The e-Office reads the text of attachments so the search finds words inside them. Word and text files need
nothing extra. PDFs need **pdftotext**, and scanned pages and photographs need **Tesseract** (OCR) and
**pdftoppm**. Many cPanel servers already have pdftotext; check in Terminal with `which pdftotext tesseract pdftoppm`.

- On a VPS or a server you manage (as root): `apt-get install -y poppler-utils tesseract-ocr` (Ubuntu/Debian) or
  `dnf install -y poppler-utils tesseract` (AlmaLinux/Rocky).
- On shared hosting, ask the host to install them. If they will not, typed PDFs (if pdftotext is there) and
  Word files are still read; scanned pages are not, and everything else works as before.
- If they are installed outside the PATH, give their full paths in `.env` (`EOFFICE_PDFTOTEXT`,
  `EOFFICE_PDFTOPPM`, `EOFFICE_TESSERACT`).

*Admin → System health → Reading scans for search* shows what is installed. Once they are, run
`php artisan records:read-attachments --again` to read the files uploaded before. Turning the feature off, the OCR
language and the most pages read per scan are under *Settings → Letters and records*.

Run `php artisan eoffice:check` at any time after installing: it checks all of the above, the
scheduler, backups and accounts (the same checks are under *Admin → System health*).

## 2. Install

### Where the files go

Put the e-Office folder **outside** `public_html`, so that only its `public` folder can be reached
from the web. For example:

```
/home/ktirs/ktirs-eoffice           ← the e-Office (app, config, storage, vendor …)
/home/ktirs/ktirs-eoffice/public    ← the only folder the web server serves
```

Then point the site at the `public` folder:

- **A subdomain** (recommended, e.g. `eoffice.irs.kt.gov.ng`): in cPanel → *Domains*, create the
  subdomain and set its **Document Root** to `ktirs-eoffice/public`.
- **The main domain**: in cPanel → *Domains*, change the main domain's document root to
  `ktirs-eoffice/public` if your host allows it. If it does not, ask the host to, or use a subdomain.
  Do not copy the whole e-Office into `public_html`: the settings file and stored documents would then
  be reachable from the web.

### Copy the code

With Git (cPanel → *Git Version Control*, or in Terminal). The e-Office is on the branch
`claude/new-session-juk113`; the repository's default branch holds other work, so name the branch:

```bash
cd ~
git clone -b claude/new-session-juk113 https://github.com/ugambo/ugambo4.git ugambo4
ln -s ~/ugambo4/ktirs-eoffice ~/ktirs-eoffice     # a shorter path, used in the rest of this guide
```

If the repository is private, the server needs a read-only **deploy key**: in Terminal run
`ssh-keygen -t ed25519 -f ~/.ssh/ktirs_deploy -N ""`, add the contents of `~/.ssh/ktirs_deploy.pub` on GitHub under
the repository's *Settings → Deploy keys* (leave *Allow write access* off), then clone with
`GIT_SSH_COMMAND="ssh -i ~/.ssh/ktirs_deploy" git clone -b claude/new-session-juk113 git@github.com:ugambo/ugambo4.git ugambo4`.

Or upload a zip of the `ktirs-eoffice` folder with *File Manager* and extract it in your home folder.

### Install the PHP packages

```bash
cd ~/ktirs-eoffice
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
chmod -R u+rwX,go-rwx storage bootstrap/cache
```

`key:generate` writes `APP_KEY` into `.env`. **Keep a copy of `APP_KEY` with the backup password**
(section 9): it decrypts two-step sign-in secrets and sessions. A restored database needs the same key.

## 3. Settings (.env)

Open `.env` in *File Manager* (or `nano .env`) and set at least the following. `.env` holds passwords:
never commit it, email it or put it in a shared folder.

```ini
APP_NAME="KTIRS e-Office"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://eoffice.irs.kt.gov.ng
APP_TIMEZONE=Africa/Lagos

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=ktirs_eoffice          # the full names cPanel shows, e.g. cpaneluser_eoffice
DB_USERNAME=ktirs_eoffice
DB_PASSWORD=the-database-password

SESSION_DRIVER=database
SESSION_LIFETIME=30
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true          # only once the site opens on https://

QUEUE_CONNECTION=database
CACHE_STORE=file

MAIL_MAILER=smtp
MAIL_HOST=mail.irs.kt.gov.ng        # cPanel → Email Accounts → Connect Devices shows these
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=eoffice@irs.kt.gov.ng
MAIL_PASSWORD=the-mailbox-password
MAIL_FROM_ADDRESS="eoffice@irs.kt.gov.ng"
MAIL_FROM_NAME="KTIRS e-Office"

EOFFICE_ADMIN_EMAIL=ict@irs.kt.gov.ng   # the first Super Admin's email
EOFFICE_SEED_DEMO=false                  # never true on the live server

EOFFICE_TWO_FACTOR_RANKS=ec,ed,director,hod,staff  # who must use two-step sign-in: everyone (section 8)

EOFFICE_BACKUP_PASSWORD=a-long-backup-password   # section 9
EOFFICE_BACKUP_KEEP_DAYS=14
EOFFICE_BACKUP_COPY_TO=                          # optional second folder

SMS_DRIVER=log                                   # text alerts: log (sends nothing) or http (section 6)
```

Other settings (all optional, with sensible defaults) are listed in `.env.example` and `config/eoffice.php`,
for example the codes of the departments that run each module (`EOFFICE_LEGAL_DEPARTMENT`, …) if the
structure differs from the seeded one.

After **any** change to `.env`, run:

```bash
php artisan optimize
```

(`optimize` caches the settings, routes and views for speed. With the cache in place, a change to `.env`
does nothing until `php artisan optimize` is run again.)

## 4. Database and the first administrator

1. cPanel → *MySQL Databases* (or *Manage My Databases*): create a database, create a user with a strong
   password, and add the user to the database with **All Privileges**. Put the names in `.env` (section 3).
   The database must use `utf8mb4` (the default on MySQL 8 and MariaDB 10.4+). The e-Office's tests and demo
   data have been run on MariaDB 10.11 as well as SQLite.
2. Create the tables and the first records:

   ```bash
   php artisan migrate --seed --force
   ```

   This creates the tables, the roles and permissions, the KTIRS structure (directorates, departments,
   units and area offices), the default settings and **one Super Admin**, `ICT-ADMIN`, with a random
   password that is **printed once**. Copy it now. With `APP_ENV=production` and `EOFFICE_SEED_DEMO=false`
   no demo users are created.
3. Cache the settings:

   ```bash
   php artisan optimize
   ```

If the `ICT-ADMIN` password is lost before the first sign-in, set a new temporary one:

```bash
php artisan tinker --execute="App\Models\User::where('staff_id','ICT-ADMIN')->first()->forceFill(['password'=>'Temp-Password-2027','must_change_password'=>true])->save();"
```

## 5. The cron entry

Everything that runs in the background (emails, reminders, the nightly backup, postings that take effect)
runs from **one** cron entry. In cPanel → *Cron Jobs*, add, under *Common Settings* "Once Per Minute":

```
cd /home/ktirs/ktirs-eoffice && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

Use the real path of the e-Office folder, and the PHP of the version chosen in section 1 (cPanel shows it,
often `/usr/local/bin/php` or `/opt/cpanel/ea-php83/root/usr/bin/php`; `which php` in Terminal shows the
default). Within two minutes, *Admin → System health* should show **Scheduler (cron): OK**.

What the scheduler runs: the email queue (every minute), the reading of attachments (every minute, in a
worker of its own so a long scan never holds up emails), the nightly backup (01:30), a backup asked for
from *Admin → Backups* (within a minute), postings (00:15), overdue and module reminders (weekday mornings,
07:10–09:12; records on Mondays; keys not returned at 18:40), retirement reminders (monthly), and clean-up of old records.

## 6. HTTPS and email

**HTTPS.** In cPanel → *SSL/TLS Status*, run AutoSSL for the e-Office's domain. When
`https://eoffice.irs.kt.gov.ng` opens with a padlock:

1. set `APP_URL=https://…` and `SESSION_SECURE_COOKIE=true` in `.env`, then `php artisan optimize`;
2. in cPanel → *Domains*, turn on **Force HTTPS Redirect** for the domain.

The e-Office already sends the security headers (HSTS on HTTPS, a content security policy, no framing).

**Email.** Create a mailbox (e.g. `eoffice@irs.kt.gov.ng`) in cPanel → *Email Accounts*; its
*Connect Devices* page shows the SMTP server and port for `.env`. To test, sign in and ask for a password
reset link for your own account, or run:

```bash
php artisan tinker --execute="Illuminate\Support\Facades\Mail::raw('Test from the e-Office', fn(\$m) => \$m->to('you@irs.kt.gov.ng')->subject('e-Office test'));"
```

Emails are sent by the queue, so they leave within a minute of the cron running. Failed emails are listed
by `php artisan queue:failed` and retried with `php artisan queue:retry all`.

**Text messages (optional).** Staff who tick *Text me (SMS)* on their profile get a text for urgent documents, a
visitor waiting and serious security incidents. With `SMS_DRIVER=log` (the default) nothing is sent: the text goes
to the log. To send real texts, take an account with an SMS gateway that accepts a JSON POST, and set:

```ini
SMS_DRIVER=http
SMS_HTTP_URL=https://the-gateway/api/send   # from the gateway's documentation
SMS_HTTP_TOKEN=the-api-token                # sent as "Authorization: Bearer …"
SMS_SENDER=KTIRS                            # the sender name registered with the gateway
SMS_HTTP_TO_FIELD=to                        # the gateway's field names, if different
SMS_HTTP_FROM_FIELD=from
SMS_HTTP_TEXT_FIELD=message
```

then `php artisan optimize`, and *Admin → System health → Send a test text to me* (your profile needs your phone
number). Every text and its result is listed there. `SMS_ENABLED=false` stops all texts.

**Scripts and the content security policy.** The e-Office runs no inline scripts: the browser is told to run only
scripts from the e-Office's own address. If a page's buttons or forms stop working after a change, open the
browser's console: a "Content Security Policy" message means something was added inline. Build the assets
(`npm ci && npm run build`) only from the repository's code; `public/build` is already built in the repository.

## 7. First sign-in and set-up

With `APP_ENV=production` every link the e-Office makes starts with `https://`, so turn HTTPS on (section 6)
**before** the first sign-in: over plain `http://` the sign-in page shows, but signing in goes nowhere.

1. Open the site and sign in as `ICT-ADMIN` with the printed password. You are asked to choose a new password
   (at least 8 characters, with upper and lower case letters and a number; use a long one).
2. Set up two-step sign-in (*Profile → Two-step sign-in*): Super Admins must use it (section 8).
3. *Admin → Settings*: the Service's name and address for letterheads, reference and file number formats,
   public holidays, upload limits, the idle sign-out time, the logo and the office stamp.
4. *Admin → Directorates / Departments / Units & Area Offices*: check the structure against the current
   organogram, or import it with *Admin → Import structure* (CSV).
5. Staff: HR enters the nominal roll (*HR → Nominal roll*, or its CSV import), then ICT
   creates accounts from *Admin → Staff without accounts*, choosing each person's rank and roles. Each new account gets a
   temporary password, to be changed at first sign-in.

   **On the first day there is no HR officer yet**, so ICT starts it:
   1. *Admin → Users → System Administrator → Edit*: tick the **HR** role for yourself and save.
   2. *HR → Nominal roll → Register staff*: register the HR officer(s) (file number, names, gender, type of employment,
      rank, email, posting).
   3. *Admin → Staff without accounts*: tick them and *Create accounts for ticked staff*. Print or copy the temporary
      passwords (shown once) and hand them over privately.
   4. Give the new accounts the **HR** role (*Admin → Users → the person → Edit*), then edit your own account again and
      untick **HR**. From then on HR registers everyone else, or imports the nominal roll from CSV
      (*HR → Nominal roll → Import*, with its template).
6. Create a **second Super Admin** (another ICT officer), so ICT is not locked out when one is away.
7. Give each module's roles to the right people (*Admin → Users → a user → Edit → Functional roles and access*): registry, HR, stores,
   revenue accounting, finance, tax audit, road taxes, tax administration, taxpayer service, ICT, transport,
   legal. The README lists what each role does.
8. Heads of departments: make sure each department has its head set, since approvals go to the head.

### Records from the old system (KTIRS-DAS)

If the Service is moving from the old KTIRS-DAS system, bring its staff, logins, ID cards, leave, attendance,
directives, tasks, memos and letters across with `php artisan legacy:import` once the structure is set up (see the
README, *What Phase 29 contains*): restore the old backup into its own database, set `LEGACY_DB_*` in `.env`, do a
trial run, fix the structure map, then run with `--commit`. Keep the old system read-only for what stays behind.

### Fingerprint clocks (ZKTeco)

Staff clock in at a ZKTeco fingerprint clock at the gate of headquarters and each area office (README, Phase 30).

**Buying.** Ask the supplier for a model whose firmware has **ADMS / Cloud Server (push)**, and preferably **HTTPS
(SSL) for the cloud server**. Clocks that only work with the supplier's desktop program over the local network can
still be used, but only by uploading their USB file. Fingerprint (or fingerprint and face) is enough; card readers are
not needed. One per gate; a second at a busy headquarters gate.

**On each clock** (menus differ a little between models):

1. Connect it to the office network (cable is best) with internet access; check *System → Date Time* and the time
   zone (West Africa, UTC+1).
2. *Comm. → Cloud Server Setting*: server address = the e-Office's domain name (e.g. `eoffice.irs.kt.gov.ng`, not
   `https://…`), port **443** with *HTTPS* on (or port 80 with HTTPS off, see below), *Enable domain name* on, proxy
   off.
3. Within a minute the clock appears in *Attendance → Fingerprint clocks* as *Waiting for approval*. Compare the
   serial number with *System → Device info* on the clock, name it (e.g. *Funtua gate*), choose its office and
   approve it. Approve only a serial number you can see on the clock itself.
4. Optional but recommended: in *Only from these addresses* put the office's public internet address (from the
   office's internet provider, or the clock's *last heard from* address once it works). The clock is then refused from
   anywhere else.
5. Enrol staff (*User Mgt. → New User*): user ID = the officer's file number (or the device ID HR gives on that page
   where the clock takes figures only), two fingers each. Names on the clock are optional.

**HTTPS on the clock.** With cPanel's *Force HTTPS Redirect* on, a clock set to plain HTTP (port 80) is redirected and
gets nothing. Use a clock with HTTPS. If a clock can only do HTTP, turn off *Force HTTPS Redirect* in cPanel and put
the redirect in `public/.htaccess` instead, leaving `/iclock` out. Add these lines straight after `RewriteEngine On`:

```apache
    # Everything to HTTPS except the fingerprint clocks (old firmware without HTTPS)
    RewriteCond %{HTTPS} off
    RewriteCond %{REQUEST_URI} !^/iclock/
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

Over HTTP the clock-ins (IDs and times) travel unencrypted, so then always fill in *Only from these addresses*.
Re-apply the lines after an update that replaces `public/.htaccess`.

**Firewall.** Nothing to open at the offices: the clock calls out to the e-Office. On the server, `/iclock` must be
reachable from the internet (it is, on cPanel). Requests are limited to 240 a minute per address.

**No internet at an office.** On the clock: *USB Manager → Download → Attendance data* (or *Data Mgt.*), then upload the
file (e.g. `1_attlog.dat`) on that clock's row in *Attendance → Fingerprint clocks*, daily or at least weekly.
Uploading the same file twice adds nothing.

**Changeover.** Leave *Settings → Attendance → How staff clock in* on *Fingerprint clocks and the dashboard* until
the clocks are in use and staff enrolled; then choose *Fingerprint clocks only, where the office has one*.

### The public landing page

The address of the e-Office opens a public landing page (README, Phase 31). Before go-live, under *Admin*: enter the
leadership (*Landing page: leadership*), check the portal addresses (*Landing page: online services*), upload the
State Government logo and a banner photo (*Settings*), and fill in *Settings → Landing page*. To open the sign-in page
directly instead, set *Public landing page* to *Go straight to the sign-in page*.

### Installing the e-Office as an app

Staff can install the e-Office on their phones and computers (README, Phase 32). Browsers offer this only on
`https://` with a valid certificate: with SSL on, open the e-Office in Chrome or Edge and check that *Install the
e-Office app* appears under your name (top right). If it does not, check that the address shows the padlock and that
`https://<address>/manifest.webmanifest` and `https://<address>/sw.js` open.

## 8. Two-step sign-in

Two-step sign-in asks for a 6-digit code from an authenticator app (Google Authenticator, Microsoft
Authenticator, Authy) after the password. A stolen password alone is then not enough to sign in.

- **Who must use it.** On the live server (`APP_ENV=production`) it is **required** for the ranks in
  `EOFFICE_TWO_FACTOR_RANKS` (by default **every rank**, as the Service decided) and for every **Super Admin**. They are taken
  to the set-up page at their next sign-in and cannot use the e-Office until it is done. Everyone else can turn
  it on under *Profile → Two-step sign-in*. To require it of fewer ranks, list them, e.g. `EOFFICE_TWO_FACTOR_RANKS=ec,ed,director`.
  Staff without a smartphone (some drivers, for example) can use an authenticator app on a basic Android phone
  or a shared office phone kept by their head of unit; otherwise leave them without an account and let their
  head of unit act for them.
  To switch the requirement off (not recommended): `EOFFICE_TWO_FACTOR_ENFORCE=false`.
- **Recovery codes.** At set-up each person gets 8 one-time recovery codes to print and keep away from the
  phone. Each signs in once if the phone is lost.
- **A new phone.** The person signs in (with the app or a recovery code), then *Profile → Two-step sign-in →
  Move to a new phone*, and scans the new code.
- **Lost phone and no recovery codes.** A Super Admin opens *Admin → Users → the person → Reset two-step
  sign-in*, after checking who is asking (in person or by phone call to a known number). The person sets it up
  again at the next sign-in. Resetting is recorded in the audit log. A Super Admin cannot reset their own;
  the second Super Admin does it.
- The phone's clock must be right (set to automatic time): codes are refused if it is more than about a minute out.

## 9. Backups and restoring

### What is backed up

Every night at 01:30 the e-Office writes one zip to `storage/app/backups` holding:

- the whole database, and
- every stored file: scans, attachments, signatures, signed PDFs, photos, the logo and stamp
  (everything under `storage/app/private`).

Backups older than `EOFFICE_BACKUP_KEEP_DAYS` (14) are deleted; the newest is always kept.
*Admin → Backups* lists them, shows the last attempt, has **Back up now**, and lets a Super Admin download a
backup (after typing their password again; each download is in the audit log). If a backup fails, the Super
Admins get a notification.

### Encrypt them

Set `EOFFICE_BACKUP_PASSWORD` (a long passphrase) and run `php artisan optimize`. Backups are then encrypted
with AES-256: a downloaded or copied backup cannot be read without the password.

**Write the backup password and the `APP_KEY` on paper, seal them, and keep them in the EC's safe (or with the
Director ICT), not on the server.** Without the backup password a backup cannot be restored; without the
`APP_KEY`, two-step sign-in must be set up again by everyone after a restore to a new server.

### Keep a copy elsewhere

A backup that sits only on the server is lost with the server. Do at least one of:

- **Weekly**: download the newest backup from *Admin → Backups* to an encrypted external drive kept in a locked
  cabinet, in a different building if possible. Keep the last 4 weeks.
- Set `EOFFICE_BACKUP_COPY_TO` to a second disk or a mounted network folder; each backup is copied there too.
- Ask the host whether cPanel's own account backups are on, and how long they are kept.

### Restoring

Restoring replaces the whole database and all stored files with those in the backup. Everything entered after
the backup was made is lost, so restore only after a serious failure, and tell the EC first.

```bash
cd ~/ktirs-eoffice
php artisan eoffice:restore storage/app/backups/ktirs-eoffice-2027-03-14-013000.zip
```

The command:

1. shows what the backup holds and asks you to confirm;
2. takes the e-Office offline (`php artisan down`);
3. takes a **safety backup** of the present state first (skip with `--no-safety` only if the disk is full);
4. replaces the database, and moves the present stored files aside to `storage/app/private-before-restore-…`
   (not deleted) before putting back the backup's files;
5. clears the caches and brings the e-Office back online.

If the backup is encrypted, `EOFFICE_BACKUP_PASSWORD` must be the password it was made with.

**To a new server:** install as in sections 2–3 with the **same `APP_KEY`**, create an empty database, run
`php artisan migrate --force` (do not seed), copy the backup zip to the server, then run `eoffice:restore`.

Test a restore once a year on a spare cPanel account or a local copy, so you know the backups work.

## 10. Go-live checklist

- [ ] `php artisan eoffice:check` shows no **FAIL** (and *Admin → System health* agrees).
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`.
- [ ] The site opens only on `https://`, with Force HTTPS on and `SESSION_SECURE_COOKIE=true`.
- [ ] The cron entry runs: *System health* shows the scheduler ran in the last minutes.
- [ ] Email arrives (password reset test).
- [ ] Text messages: either `SMS_DRIVER=log` on purpose, or the gateway set up and *Send a test text to me* arrives.
- [ ] A few pages checked with the browser's console open: no "Content Security Policy" errors.
- [ ] `EOFFICE_BACKUP_PASSWORD` is set; the backup password and `APP_KEY` are written down and kept safe; a
      backup has been made (*Back up now*) and downloaded once to check it opens.
- [ ] Two Super Admins, both with two-step sign-in on. `ICT-ADMIN` has a new password (or is deactivated once
      named ICT accounts exist).
- [ ] No demo users. If the database was ever seeded with demo data, deactivate every `DEMO-` account and retire
      their HR records (*Admin → Users*, search `DEMO-`) — or, better, start the live database fresh.
- [ ] The structure matches the organogram, every department has its head, and the letterhead, logo and stamp are
      the real ones (the KTIRS logo is bundled; the office stamp must be uploaded).
- [ ] Staff accounts created with the right ranks and roles; everyone has been shown how to set up two-step
      sign-in.
- [ ] If moving from KTIRS-DAS: `legacy:import --commit` done, its report checked by HR and ICT, temporary
      passwords handed out (and any `first-sign-in` CSV deleted), `LEGACY_DB_*` removed from `.env`.
- [ ] Fingerprint clocks: each one approved with the right office and (if possible) its office address; a test
      clock-in shows under *Latest clock-ins*; staff enrolled; *How staff clock in* set as intended.
- [ ] On a phone, *Install the e-Office app* (or, on an iPhone, *Share → Add to Home Screen*) works and the app opens
      on the sign-in page.
- [ ] Staff have the user guide (`USER-GUIDE.md`) and a short training session.

## 11. Updating to a new version

```bash
cd ~/ugambo4/ktirs-eoffice
php artisan down
php artisan eoffice:backup --note="Before updating"
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan up
```

Read the README's "Upgrading an existing install" section for the version: some updates also need
`php artisan db:seed --class=RolesAndPermissionsSeeder --force` (new roles) or new `.env` settings.
If something goes wrong after an update, restore the "Before updating" backup (section 9) and go back to the
previous code (`git checkout <previous commit>`).

## 12. Troubleshooting

| Problem | What to do |
|---|---|
| A white page or "500 Server Error" | Look at the newest file in `storage/logs/`. Common causes: `storage` or `bootstrap/cache` not writable (`chmod -R u+rwX storage bootstrap/cache`), a missing PHP extension, `.env` changed without `php artisan optimize`. Never turn `APP_DEBUG` on for the live site to see the error; read the log instead. |
| Every page except the home page shows "Not Found" | The document root is not the `public` folder, or `public/.htaccess` was not uploaded (it is a hidden file: turn on *Show Hidden Files* in File Manager). |
| The sign-in page shows but signing in does nothing, or links fail | HTTPS is not on yet: production makes every link `https://`. Run AutoSSL and turn on *Force HTTPS Redirect* (section 6). |
| "419 Page Expired" on a form | The session ended (idle longer than the timeout) — sign in again. If it happens at once, `SESSION_SECURE_COOKIE=true` is set while the site is opened over `http://`. |
| No emails | `MAIL_*` settings, then `php artisan queue:failed`. Make sure the cron entry runs. |
| *System health*: scheduler never ran | The cron entry's path or PHP path is wrong. Run the command from the cron entry in Terminal to see the error. |
| Backups fail | *Admin → Backups* shows the error. Usually the disk is full (backups need room for a full copy) or the `zip` extension is off. |
| Someone is locked out after 5 wrong passwords | They wait 15 minutes, or a Super Admin resets their password (*Admin → Users*). |
| Someone lost their phone | Section 8. |
| No Composer on the server | Run `composer install --no-dev --optimize-autoloader` on another computer with the same PHP version, then upload the `vendor` folder. |
