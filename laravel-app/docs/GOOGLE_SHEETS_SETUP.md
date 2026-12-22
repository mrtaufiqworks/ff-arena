# Google Sheets Setup (Private Data Vault)

Cost: free (Google Cloud project with Sheets API; no billing account required for normal quotas).

## 1. Google Cloud project
1. Sign in at https://console.cloud.google.com with the **organiser's** Google account (2-Step Verification ON).
2. Create project `ff-arena-2027`.
3. APIs & Services → Library → enable **Google Sheets API** and **Google Drive API**.

## 2. Service account (for Sheets)
1. IAM & Admin → Service Accounts → Create: `ffarena-vault`. No roles needed.
2. Keys → Add key → JSON → download.
3. Upload the JSON to the server **outside** `public_html`, e.g. `/home/CPANELUSER/ffarena-secrets/service-account.json`, then `chmod 600`.
4. `.env`: `FF_GOOGLE_SERVICE_ACCOUNT_JSON=/home/CPANELUSER/ffarena-secrets/service-account.json`.
5. Delete the downloaded copy from your PC after uploading (keep one copy in the offline key store).

## 3. Spreadsheet(s)
You may use **one** spreadsheet for all six vault tabs (simplest) or separate spreadsheets.
1. In Google Drive create spreadsheet `FF ARENA Private Vault 2027`.
2. Share → add the service-account email (`ffarena-vault@ff-arena-2027.iam.gserviceaccount.com`) as **Editor**. Untick "Notify".
3. Copy the spreadsheet ID from its URL `https://docs.google.com/spreadsheets/d/<ID>/edit`.
4. `.env` (same ID six times if using one spreadsheet):
```
FF_DATA_VAULT_DRIVER=google_sheets
FF_SHEET_USERS_ID=<ID>
FF_SHEET_PLAYERS_ID=<ID>
FF_SHEET_PAYMENTS_ID=<ID>
FF_SHEET_DOCUMENTS_ID=<ID>
FF_SHEET_REFUNDS_ID=<ID>
FF_SHEET_CONSENT_ID=<ID>
```
5. `php artisan config:clear && php artisan ffarena:vault-init` → creates tabs `PRIVATE_USERS`, `PRIVATE_PLAYERS`, `PRIVATE_PAYMENTS`, `PRIVATE_DOCUMENTS`, `PRIVATE_REFUNDS`, `CONSENT_RECORDS` with header rows.
6. `php artisan ffarena:health` → all vault checks OK.

## 4. What you will see in the sheet
Column A is the record UUID; other cells look like `d1:…base64…` — ciphertext. This is intended. **Do not edit, sort or delete rows by hand**: the app locates rows by column A, and a manual edit corrupts the authentication tag (the app will refuse to decrypt that cell).

## 5. Safety rules
- Share only with the service account and, if needed, view access for the Super Admin. Never "Anyone with the link".
- Version history (File → Version history) is your extra undo.
- Quotas: ~300 read/write requests per minute per project. Registration traffic for 32 teams is far below this; the outbox retries automatically if Google throttles.

## 6. Alternative: local encrypted vault
If Google is not available, set `FF_DATA_VAULT_DRIVER=local_encrypted`. Data is stored encrypted under `storage/app/private-vault` on the hosting account. This is an explicit opt-in: it puts all personal data on the same server as MySQL (less separation). Backups then become essential.

## 7. Troubleshooting
| Symptom | Fix |
|---|---|
| `403 PERMISSION_DENIED` | Spreadsheet not shared with the service-account email, or Sheets API not enabled |
| `404` | Wrong spreadsheet ID in `.env`; run `php artisan config:clear` |
| `invalid_grant` / JWT error | Server clock wrong, or JSON key revoked — create a new key |
| Players stuck in `PENDING_SYNC` | Admin → Integration Health → see error → fix → Retry |
