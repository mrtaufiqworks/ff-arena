# Security Guidelines

These are the controls the code actually implements, plus the operational rules the organiser must follow. Nothing here is a compliance claim; it is a description of what exists and what remains the operator's responsibility.

## 1. Data placement
| Data | Where | Protection |
|---|---|---|
| Names, MyKad, DOB, phone, email, SPM no., guardian/payer details, consent | Private Data Vault (Google Sheets, or local encrypted store) | AES-256-GCM per cell, AAD = `sheet|record|column`, key ID prefix for rotation |
| Photos, certificates, guardian consent, receipts, refund proof | Private Document Vault (Google Drive, or local encrypted store) | Whole file AES-256-GCM with the separate file key; never in `public/` |
| Lookups (login email, MyKad, SPM, receipt duplicates) | MySQL | HMAC-SHA256 with **separate** purpose keys — never plain hashes |
| Display hints | MySQL | Masked last-4 of MyKad only |
| QR credential | Player's card only | MySQL stores SHA-256 of the HMAC credential; regeneration revokes |
| Team logos | `public/uploads/logos` | Public by design; re-encoded to strip metadata |

## 2. Keys
- Generate with `php artisan ffarena:generate-keys`. Keys: `FF_DATA_KEY`, `FF_FILE_KEY`, `FF_FP_MYKAD_KEY`, `FF_FP_EMAIL_KEY`, `FF_FP_SPM_KEY`, `FF_FP_RECEIPT_KEY`, `FF_QR_KEY`, plus Laravel `APP_KEY`.
- Store a copy **offline** (password manager + printed copy in a sealed envelope held by two committee members). Losing `FF_DATA_KEY`/`FF_FILE_KEY` makes the vault and backups unreadable.
- Never commit `.env`; never paste keys in chat/email; `chmod 600 .env`.
- Rotation: add a new key ID, keep the old key for decryption, re-save records over time. Fingerprint keys cannot be rotated without recomputing all fingerprints (requires decrypting the vault).

## 3. Authentication
- Passwords: Argon2id when available (bcrypt fallback); captains min 10 chars with letters + numbers; staff with MFA min 12 with mixed case, numbers and symbols; changing a password revokes other sessions.
- MFA (TOTP + 8 single-use recovery codes) mandatory for Super Admin and Admin; replay of a used code is rejected.
- Step-up re-authentication (`reauth`) for: revealing private data, exports with private data, backups/restore, purge, role changes.
- Login lookup by email fingerprint; generic errors; per-account and per-IP throttling; idle timeout ⚙ `FF_SESSION_IDLE_MINUTES`.
- Session cookies: `Secure`, `HttpOnly`, `SameSite=Lax`, encrypted, DB-stored (revocable).

## 4. Authorisation
- 4 roles (SUPER_ADMIN, ADMIN, MARSHAL, CAPTAIN) with permission middleware **and** object policies. Captains are always scoped to their own team; IDs in URLs are UUIDs but are never trusted alone.
- Every private document download goes through `/documents/{id}` → policy → audit log → `no-store`.

## 5. Input and output
- Server-side validation for every field; uppercase/normalisation done server-side.
- Uploads: size limits, magic-byte checks, images re-encoded (GD), PDFs scanned for active content (`/JavaScript`, `/OpenAction`, `/Launch`, `/EmbeddedFile`, `/AA`, `/RichMedia`, `/XFA`) and rejected.
- CSV exports: UTF-8 BOM and formula-injection guard (`=`, `+`, `-`, `@`, tab, CR prefixed).
- Blade auto-escaping; no `{!! !!}` with user data.

## 6. HTTP hardening
- CSP with per-request nonce, `frame-ancestors 'none'`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` (camera only for self — needed by the scanner).
- HSTS only after HTTPS is confirmed (`FF_HSTS=true`).
- `public/.htaccess` denies dotfiles, backups, `composer.*`, `*.sql`, `*.zip`, `*.log` and forces HTTPS.
- Authenticated pages send `Cache-Control: no-store`; the service worker caches only `/build/assets`, `/icons`, `offline.html` — never pages or documents.

## 7. Audit
- Append-only (application level) `audit_logs` with actor, action, target, redacted metadata, IP, user agent. Security events (login failures, MFA failures, throttling) in `security_events`.
- Limitation: a DB user with DELETE can still alter rows (shared hosting). Keep regular encrypted backups off-server.

## 8. Operator rules
1. `APP_DEBUG=false` in production, always.
2. Use separate staff accounts; never share the Super Admin login. Remove marshal accounts after the event.
3. Only download exports with private data when needed; delete local copies after use.
4. Use the organiser's Google account with 2-Step Verification for Drive; restrict spreadsheet sharing to the service account and named committee members.
5. Download backups (Admin → Backups) to an encrypted offline drive weekly during registration and daily during event week.
6. After the event, run the retention purge on schedule (see PRIVACY_AND_DATA_RETENTION.md).
