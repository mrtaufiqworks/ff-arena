# Privacy and Data Retention

> Template for the organiser. It describes what the software does. The organiser remains the data controller under Malaysia's Personal Data Protection Act 2010 (PDPA, as amended 2024) and must have the Privacy Notice and consent wording reviewed by a qualified person. This document is not legal advice and not a compliance certificate.

## 1. What is collected and why
| Data subject | Data | Purpose | Store |
|---|---|---|---|
| Captain | name, email, phone | account, notices, contact | Data Vault (encrypted) |
| Player | name, MyKad, DOB (derived), phone, email, SPM candidate no. & year, original school, photo, SPM certificate (alumni) | eligibility, identity at check-in, Player Card | Data Vault / Document Vault (encrypted) |
| Guardian (players under 17 ⚙) | signed consent document | consent for a minor to take part | Document Vault (encrypted) |
| Payer | name, transaction ref, receipt | fee verification | Data Vault / Document Vault |
| Refund payee | bank details text, proof | refund | Data Vault / Document Vault |
| All users | IP, user agent, actions | security & audit | MySQL audit log |

Public by default: team names, school, logos, fixtures, results, standings. Player names on public pages are **off** by default (⚙ `public_player_names`).

## 2. Minimisation
- MySQL keeps only HMAC fingerprints and masked last-4 digits of MyKad; birth year (not full DOB) is used for eligibility display.
- Staff screens mask private data by default; revealing requires an admin role + step-up re-authentication and is audited.
- Exports without private data are the default; "include private data" needs re-authentication and is audited.

## 3. Consent
- Captain accepts Terms and Privacy Notice at registration (version recorded in `consent_references`, text in vault).
- Each player declaration is captured by the captain on registration (`declaration` field).
- Under-17 players: guardian consent document required before approval.

## 4. Retention schedule
| Item | Retention | Mechanism |
|---|---|---|
| Player/captain/payer personal data, documents | ⚙ **180 days after the event end** | Admin → Privacy → Purge (re-auth) or `php artisan ffarena:retention --execute` |
| Player Cards / QR | expire ⚙ 24 h after event end | `ffarena:expire-credentials` (hourly) |
| Results, standings, team names | kept (historical record, no personal identifiers) | — |
| Audit logs | keep with event records; redacted metadata | manual |
| Encrypted backups | newest ⚙ `FF_BACKUP_KEEP` (14) on server | auto-prune; offline copies: delete within 30 days after the purge date |
| Outbox payloads | deleted on success; DONE jobs pruned after 60 days | scheduler |
| Password reset / verification tokens | expire; pruned after 7 days | scheduler |

The daily scheduled `ffarena:retention` run is a **dry run** — it only reports what is due. Actual deletion is always an explicit, audited human action.

## 5. What purge does
For each player: vault row deleted (outbox `VAULT_DELETE`), consent rows deleted, all documents deleted from Drive/local vault, MySQL fingerprints overwritten, masked digits replaced with `XXXX`, eligibility snapshot and notes cleared, status set to `RELEASED` if active, `personal_data_purged_at` stamped. For captains: vault row deleted, login disabled, MFA secrets/sessions/notifications removed. Payment and refund vault rows deleted. Every purge is audit-logged.

Backups created **before** a purge still contain encrypted copies until they age out; delete offline copies accordingly.

## 6. Data subject requests
Captains can submit access / correction / deletion requests (Captain → Data Requests). Admin → Data Requests tracks status (`OPEN → IN_PROGRESS → COMPLETED / REJECTED`) with notes. A single player can be purged from Admin → Privacy by typing the player code to confirm (re-auth); approved players of a locked squad cannot be purged before the event ends. Respond within the timeframe stated in your Privacy Notice (PDPA access requests: 21 days).

## 7. Breach response (summary)
1. Contain: rotate `APP_KEY`/passwords, revoke sessions (change Super Admin password; suspend accounts), disconnect Drive in Integration Health.
2. Assess using audit logs and security events.
3. Notify according to current PDPA requirements and the organiser's policy.
4. Record actions taken.
