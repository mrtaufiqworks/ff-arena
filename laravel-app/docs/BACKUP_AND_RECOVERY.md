# Backup and Recovery

## 1. What a backup contains
An FF ARENA backup is one file `storage/app/backups/ffarena-YYYYMMDD-HHMMSS-xxxxxx.ffbak`:
- `database.json` — every application table (framework cache/session/job tables excluded)
- `vault.json` — Private Data Vault rows **as stored** (cells already encrypted)
- `documents/*` — private files **as stored** (already encrypted) — optional
- `manifest.json` — SHA-256 of each component

The ZIP is then encrypted as a whole with `FF_FILE_KEY` (AES-256-GCM). The file is useless without the keys; equally, **the keys are useless without the backup** — store both, separately.

## 2. Schedule
| When | What | How |
|---|---|---|
| Daily 03:15 (cron) | DB + vault, no documents | `ffarena:backup --no-documents` |
| Weekly during registration, daily in event week | Full backup incl. documents, downloaded offline | Admin → Backups → Create (full) → Download |
| Before any risky change (upgrade, mass import, purge) | Full | Admin → Backups or `php artisan ffarena:backup` |

Server keeps the newest `FF_BACKUP_KEEP` (default 14) backups. Google Sheets/Drive also keep their own version history — an extra safety net, not a replacement.

## 3. Admin UI
Admin → Backups (permission `backups.manage`, step-up re-auth): create (vault rows always included; tick "include documents" for a full backup), verify (decrypts and checks manifest hashes without restoring), download, delete. All actions audit-logged.

## 4. Restore (CLI only — deliberate)
Restore replaces all application data. Do it on a **staging copy first** whenever possible.
```bash
cd ~/ffarena
php artisan down
php artisan ffarena:restore ffarena-20270601-031500-a1b2c3.ffbak --verify-only      # integrity check
php artisan ffarena:backup                                                     # safety backup of current state
php artisan ffarena:restore ffarena-20270601-031500-a1b2c3.ffbak --force             # full restore
#   --skip-vault       keep current Google Sheets rows
#   --skip-documents   keep current Drive files
php artisan config:clear && php artisan up
```
A backup file downloaded earlier must be uploaded back into `~/ffarena/storage/app/backups/` (File Manager) before restoring. **Never rename a backup file** — its filename is bound into the encryption (AAD), so a renamed file fails to decrypt.

Restore order: tables are deleted children-first and inserted parents-first (foreign-key dependency order), inside a transaction. The same `.env` keys used at backup time must be present.

## 5. Recovery scenarios
| Scenario | Action |
|---|---|
| Accidental deletion/edit by staff | Check audit log; restore one record manually from a verified backup on staging, re-enter via admin UI |
| MySQL corrupted / lost | Recreate DB, `php artisan migrate --force`, restore latest backup with `--skip-vault --skip-documents` if Google is intact |
| Google Sheet tab damaged | Use Sheets version history; or restore with `--skip-documents` |
| Hosting account lost | New hosting → deploy code → same `.env` keys → upload backup → restore → reconnect Drive |
| `.env` lost but keys backed up offline | Recreate `.env` from template + offline keys |
| Keys lost | Encrypted data cannot be recovered. Operational MySQL data (teams, fixtures, results) remains; personal data must be re-collected |
| Matchday internet outage | See MATCHDAY_CONTINGENCY_PLAN.md |

## 6. Restore test (do once before go-live)
1. Create a full backup and download it.
2. On a staging subdomain/DB with the same keys: upload, `--verify-only`, then restore.
3. Log in, open a player, download a document, compare counts on the dashboard.
4. Record the date and result in the Acceptance Checklist.
