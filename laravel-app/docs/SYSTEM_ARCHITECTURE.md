# System Architecture (Phases 1–8)

## Layers
Routes → Middleware (SecurityHeaders, SetLocale, AccountGuard, role/permission, reauth, throttle) → thin Controllers → Policies (object-level authorisation) → Services (business rules, transactions) → Eloquent models / Vault adapters.

## Hybrid storage (spec §5)
| Store | Holds | Access |
|---|---|---|
| MySQL | Operational data, statuses, HMAC fingerprints, masked last-4 of MyKad, jerseys, audit | Backend only |
| Private Data Vault (`SheetTransport`) | Names, MyKad, DOB, phone, email, SPM no., payer data, consent | Encrypted per cell (AES-256-GCM, AAD = sheet\|record\|column) before leaving the server |
| Private Document Vault (`DocumentVault`) | Certificates, photos, receipts | Files encrypted with file key before upload; served only via `/documents/{id}` after policy check + audit |

Drivers: `google_sheets` / `google_drive` (default) or `local_encrypted` (explicit admin opt-in). In-memory drivers are refused outside `APP_ENV=testing`.

Google Sheets: service-account JWT (RS256 via OpenSSL, no SDK), `valueInputOption=RAW`, rows located by record ID in column A, per-sheet lock against duplicate appends.
Google Drive: organiser OAuth refresh token (service accounts have no quota), `drive.file` scope, idempotent upload via `appProperties.ff_document_id`.

## Transactional outbox (spec §5.5)
`integration_jobs` rows are written inside the same MySQL transaction as the business record, with a unique idempotency key and encrypted payload. After commit the request attempts delivery inline; `ffarena:sync` (cron, 50 s budget) retries with exponential backoff (max 8 attempts → FAILED, visible in Admin → Integration Health with Retry). Payloads are deleted on success. A player stays `PENDING_SYNC` until every job for it succeeds; approval is blocked otherwise.

## Concurrency
"Nullable active key" unique columns (`active_identity_key`, `active_alumni_spm_key`, `active_home_key`, `active_away_key`, `active_file_key`, attendance `active_key`) let the database reject duplicates among active records only. Team rows are locked (`SELECT … FOR UPDATE`) during capacity/quota checks.

## Cryptography
Separate 256-bit keys: data, file, MyKad FP, email FP, SPM FP, receipt FP, QR. Key IDs embedded in ciphertext for rotation. Fingerprints are HMAC-SHA256, never plain SHA-256.

## State machines
`app/Enums/*Status.php` declare allowed transitions; services call `assertTransitionTo()`. Status columns are never mass-assignable.

## Module map (Phases 5–8)
| Module | Services | Notes |
|---|---|---|
| Accreditation | `Accreditation/QrCredentialService`, `CardService` | Cards issued on squad lock; PDF via dompdf (`resources/views/pdf/cards.blade.php`), PNG via GD + bundled DejaVu fonts; QR via bacon-qr-code (SVG for PDF/HTML, GD PNG) |
| Check-in | `CheckinService` | scan → validate → cache token (180 s, bound to marshal) → confirm → `attendance` (unique `active_key`); manual & reverse require justification |
| Competition | `GroupService`, `FixtureService`, `MatchService`, `StandingsService`, `DisciplineService` | CSPRNG draw; greedy court/time scheduler with rest-time constraint; recursive tie-breakers incl. head-to-head mini-league and HMAC drawing of lots; result approval with history; knockout generation |
| Reports | `Reports/ReportService`, `PdfRenderer` | 14 reports, CSV (BOM + formula guard) / PDF / print; private columns only with permission + re-auth |
| Privacy | `Privacy/RetentionService`, `Privacy/BackupService` | Purge through the outbox (`VAULT_DELETE`, `DOCUMENT_DELETE`); encrypted backups; dependency-ordered restore |
| PWA | `public/manifest.webmanifest`, `public/sw.js`, `offline.html` | Service worker caches only static build assets and icons — never pages or private data |

## Request flow: QR check-in
```
Marshal phone (scanner.js: jsQR / BarcodeDetector)
   └─ POST /marshal/scan {credential}
        └─ CheckinService::scan → hash lookup in qr_credentials → card/player/team/squad/discipline checks
             └─ JSON {token, player summary + photo URL}
   └─ marshal compares photo → POST /marshal/checkin/confirm {token}
        └─ CheckinService::confirm → DB transaction → attendance row (unique) → audit log
```

## Scheduled jobs (single cron, every 5 min)
`ffarena:sync`, `queue:work --stop-when-empty`, `ffarena:expire-credentials` (hourly), `ffarena:backup --no-documents` (03:15), `ffarena:retention` dry run (04:10), token/outbox cleanup (daily). See `deploy/cron.txt`.

## Directory layout
```
app/Console/Commands      artisan commands (keys, vault, sync, backup, restore, retention, expiry, health)
app/Enums                 status enums with transition rules
app/Http/Controllers      Public, Auth, Captain*, Marshal, Admin/*
app/Services              business logic (Auth, Registration, Accreditation, Competition, Reports, Privacy, Vault, Integration, Crypto, Uploads, Normalizers)
app/Support               PolicyDefaults
resources/views           Blade (public, auth, captain, marshal, admin, pdf)
lang/en, lang/ms          full bilingual strings (key parity checked)
deploy/                   Namecheap templates (split public_html index.php, root .htaccess, cron)
docs/                     this documentation
tests/                    Unit + Feature (PHPUnit / Pest-style)
```
