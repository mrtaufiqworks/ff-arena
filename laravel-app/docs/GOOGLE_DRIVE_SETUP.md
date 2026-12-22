# Google Drive Setup (Private Document Vault)

Service accounts have no Drive storage quota of their own, so FF ARENA stores documents in the **organiser's** Drive using OAuth with the narrow `drive.file` scope (the app can only see files it created). Files are encrypted before upload, so Drive holds ciphertext only.

## 1. OAuth consent screen
1. Same Cloud project as Sheets → APIs & Services → OAuth consent screen.
2. User type: **External** (or Internal if the organiser uses Google Workspace).
3. App name `FF ARENA`, support email, developer email. Scopes: `.../auth/drive.file` and `email`.
4. Publishing status: click **Publish app** ("In production"). In "Testing" mode Google expires refresh tokens after **7 days**, which would break uploads. With only the `drive.file` scope, verification is not normally required for a single organiser account; Google may show an "unverified app" screen once — continue as the organiser.

## 2. OAuth client
1. Credentials → Create credentials → OAuth client ID → **Web application**.
2. Authorised redirect URI: `https://YOUR-DOMAIN/admin/integrations/drive/callback` (exact, HTTPS).
3. Copy Client ID / Secret to `.env`:
```
FF_DOCUMENT_VAULT_DRIVER=google_drive
FF_GOOGLE_OAUTH_CLIENT_ID=...
FF_GOOGLE_OAUTH_CLIENT_SECRET=...
FF_GOOGLE_DRIVE_FOLDER_ID=          # optional: ID of a folder you created, e.g. "FF ARENA Vault"
```
4. `php artisan config:cache`.

## 3. Connect
1. Log in as Super Admin → Admin → **Integration Health** → **Connect Google Drive**.
2. Choose the organiser account → Allow.
3. The page shows Drive "Connected" with the account email. The refresh token is stored encrypted in the database.

## 4. Operation
- Uploads go to staging (encrypted) first, then to Drive through the outbox; failures retry automatically (Integration Health shows them).
- Files are named by document UUID; metadata `appProperties.ff_document_id` makes uploads idempotent.
- Downloads always go through the app (`/documents/{id}`) — never share Drive links.
- Do not move/rename files in Drive by hand; deleting them breaks document access.

## 5. Token problems
| Symptom | Fix |
|---|---|
| "invalid_grant" after a week | App still in Testing mode → publish → reconnect |
| Organiser changed Google password / revoked access | Reconnect from Integration Health |
| `redirect_uri_mismatch` | Redirect URI must exactly match the domain and `https://` |

## 6. Alternative
`FF_DOCUMENT_VAULT_DRIVER=local_encrypted` keeps encrypted files under `storage/app/private-vault/documents` on the host (counts against hosting disk quota; back up with documents).
