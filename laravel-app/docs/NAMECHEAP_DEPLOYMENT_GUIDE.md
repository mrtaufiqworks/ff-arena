# Namecheap Shared Hosting Deployment Guide

Target: Namecheap Stellar / Stellar Plus / Stellar Business (cPanel, LiteSpeed/Apache, PHP selector, MySQL, cron, AutoSSL). No extra paid services are needed. Commands assume SSH (Terminal in cPanel). Replace `CPANELUSER` and `arena.example.com`.

> Nothing in this guide makes the system "certified" or "compliant". It is the procedure the software was designed for; verify each step.

## 0. Prepare on your PC
```bash
# in the project folder (needs PHP 8.3, Composer, Node 20+)
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```
Zip the project **without** `.env`, `node_modules`, `storage/logs/*`, `storage/app/private-*`, `storage/app/backups/*`, `database/*.sqlite`. Keep `vendor/` and `public/build/` (shared hosting usually has no Node; Composer is available but uploading `vendor/` avoids memory limits).

## 1. PHP
cPanel → **Select PHP Version** → 8.3 (or newer supported). Extensions ON: `openssl, sodium, gd, pdo_mysql, mysqlnd, mbstring, fileinfo, intl, exif, curl, zip, bcmath, ctype, dom, tokenizer, xml`.
Options: `memory_limit 256M`, `upload_max_filesize 8M`, `post_max_size 20M`, `max_execution_time 60`, `display_errors Off`.

## 2. Upload
1. File Manager → home folder (`/home/CPANELUSER`) → upload zip → Extract → rename folder to `ffarena`.
2. Copy `deploy/project-root.htaccess` to `/home/CPANELUSER/ffarena/.htaccess`.
3. Never place the whole project inside `public_html`.

## 3. Document root — choose ONE
**A. Subdomain (recommended):** cPanel → Domains → Create `arena.example.com` with document root `/home/CPANELUSER/ffarena/public`.

**B. Main domain must use public_html (split layout):**
```bash
cp -r ~/ffarena/public/. ~/public_html/
cp ~/ffarena/deploy/public_html/index.php ~/public_html/index.php
```
The template sets `$project = dirname(__DIR__).'/ffarena'` and `usePublicPath()`. After every `npm run build`, copy `public/build` again. Team logos are written to `public_html/uploads/logos` in this layout.

## 4. Database
cPanel → **MySQL Database Wizard**: database `CPANELUSER_ffarena`, user `CPANELUSER_ffapp` with a long random password, privileges **ALL PRIVILEGES on that database only**. Character set utf8mb4 (default).

## 5. Environment file
```bash
cd ~/ffarena
cp .env.example .env
chmod 600 .env
php artisan key:generate
php artisan ffarena:generate-keys      # prints FF_* keys — paste them into .env (File Manager editor or nano)
```
Edit `.env`: `APP_URL`, `DB_*`, `MAIL_*` (cPanel → Email Accounts → create `noreply@` → Connect Devices for SMTP host/port 465), Google settings (sections 8–9). Keep `APP_ENV=production`, `APP_DEBUG=false`, `FF_HSTS=false` for now.

**Back up the keys now**: copy the whole `.env` to the offline key store (password manager + printed copy). Without `FF_DATA_KEY` and `FF_FILE_KEY` nothing in the vault or backups can be read.

## 6. Install schema and first admin
```bash
php artisan migrate --force
php artisan db:seed --force          # roles, permissions, FUTSAL FIESTA 2027 edition, defaults
php artisan ffarena:create-super-admin
```
Log in at `/login` → you are forced to enrol MFA (Google Authenticator / Microsoft Authenticator / Aegis). Save the 8 recovery codes offline.

## 7. SSL and HSTS
cPanel → **SSL/TLS Status** → Run AutoSSL. Open `https://arena.example.com` — padlock OK. Then set `FF_HSTS=true` and `php artisan config:cache`.

## 8. Google Sheets (Private Data Vault)
Follow `GOOGLE_SHEETS_SETUP.md`, then:
```bash
php artisan config:clear
php artisan ffarena:vault-init
php artisan ffarena:health
```

## 9. Google Drive (Private Document Vault)
Follow `GOOGLE_DRIVE_SETUP.md` → Admin → Integration Health → Connect Google Drive.

## 10. Cron
cPanel → **Cron Jobs** → Common setting "Once Per Five Minutes":
```
cd /home/CPANELUSER/ffarena && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```
(Check the PHP path with `which php`; on some servers it is `/opt/cpanel/ea-php83/root/usr/bin/php`.) See `deploy/cron.txt` for what runs.

## 11. Optimise
```bash
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
```
Re-run after every `.env` or code change (`php artisan optimize:clear` first).

## 12. Organiser configuration (Admin portal)
1. **Settings**: event date/times, venue, fee, the four registration windows (real dates), max teams (32), squad/eligibility (oldest birth year 2005, no minimum age), guardian consent under 17, contact email/phone/WhatsApp/address, bank/payment instructions, competition rules, discipline, retention.
2. **Schools**: paste the official list (one school per line, optional `NAME | CATEGORY | STATE`) or import CSV.
3. **Users**: create Admin and Marshal accounts.
4. **Announcements**: publish the opening notice.
5. Review the Privacy Policy / Terms / Rules pages (`resources/views/public/privacy|terms|rules.blade.php`, strings in `lang/en` and `lang/ms`) with the committee before opening registration.

## 13. Verification (must all pass)
| Check | Expected |
|---|---|
| `https://DOMAIN/.env` | 403/404 |
| `https://DOMAIN/composer.json`, `/storage/logs/laravel.log`, `/storage/app/backups/` | 403/404 |
| `http://DOMAIN` | redirects to https |
| `php artisan ffarena:health` | all OK |
| Register a test captain with a real mailbox | verification email arrives |
| Register a test team + 6 players with synthetic data, approve, lock | cards generated, QR scans on a phone |
| `php artisan ffarena:backup` then Admin → Backups → Verify | verified |
| Delete the test team/players (Admin → Privacy) before opening registration | — |
| Response headers (browser devtools) | CSP, X-Content-Type-Options, Referrer-Policy present |

## 14. Updating the application later
```bash
php artisan down
php artisan ffarena:backup
# upload new code (keep .env, storage/)
php artisan migrate --force
php artisan optimize:clear && php artisan config:cache route:cache view:cache
php artisan up
```

## 15. phpMyAdmin
Allowed for inspection only. Never edit status columns, fingerprints, or `audit_logs` by hand; never export tables to share — use the app's reports (redacted by default).

## 16. Resource limits
Shared hosting has CPU/entry-process limits. The app avoids daemons (no queue worker, no websockets); Card PDFs are generated per team (or per selection) rather than for the whole tournament at once. If the host throttles during peak registration, Integration Health will show retries — they complete automatically.
