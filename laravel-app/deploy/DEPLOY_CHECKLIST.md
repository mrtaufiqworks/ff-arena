# Deployment quick checklist (see docs/NAMECHEAP_DEPLOYMENT_GUIDE.md for detail)

- [ ] PHP 8.3+ with openssl, sodium, gd, pdo_mysql, mbstring, fileinfo, intl, exif, curl, zip
- [ ] `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build` done locally
- [ ] Project uploaded to `~/ffarena` (outside public_html); `deploy/project-root.htaccess` copied to `~/ffarena/.htaccess`
- [ ] Document root → `~/ffarena/public` **or** split layout using `deploy/public_html/index.php`
- [ ] `.env` created from `.env.example`, `chmod 600 .env`, `APP_DEBUG=false`, `APP_ENV=production`
- [ ] `php artisan key:generate` + `php artisan ffarena:generate-keys` — output pasted into `.env` and copied to an offline backup
- [ ] `php artisan migrate --force && php artisan db:seed --force`
- [ ] `php artisan ffarena:create-super-admin` → log in → enrol MFA
- [ ] Google: service account JSON outside web root; spreadsheets shared; `php artisan ffarena:vault-init`
- [ ] Admin → Integration Health → connect Google Drive (OAuth) → all green
- [ ] Admin → Settings: dates, windows, fees, contact, bank details, guardian rule, competition rules
- [ ] Admin → Schools: paste official school list
- [ ] AutoSSL active → `FF_HSTS=true` → `php artisan config:cache`
- [ ] Cron line from `deploy/cron.txt` added
- [ ] `php artisan ffarena:health` passes; `php artisan ffarena:backup` succeeds; test restore on a staging copy
- [ ] `/.env`, `/composer.json`, `/storage/logs/laravel.log`, `/storage/app/backups/` return 403/404
