# Threat Model (STRIDE, lightweight)

Scope: FF ARENA web app on Namecheap shared hosting, MySQL, Google Sheets/Drive vaults, staff and captain browsers, marshal phones.

## Assets
1. Personal data of players (mostly young people, some under 17) and guardians.
2. Identity documents, certificates, photos, receipts.
3. Integrity of eligibility decisions, results, standings, discipline.
4. Matchday admission (QR credentials).
5. Encryption and HMAC keys, Google credentials.

## Trust boundaries
Internet ⇄ web server · web server ⇄ MySQL (same host) · web server ⇄ Google APIs · staff browsers · marshal devices on venue Wi-Fi/mobile data.

## Threats and mitigations
| # | Threat (STRIDE) | Mitigation in code | Residual risk / operator action |
|---|---|---|---|
| 1 | Account takeover of admin (S) | Argon2id, MFA mandatory, step-up re-auth, throttling, generic errors, session revocation | Phishing of MFA codes possible → staff briefing |
| 2 | Captain reading another team's data (I/E) | Object policies on every team/player/document route; UUIDs; tests cover IDOR | — |
| 3 | DB dump leaks identities (I) | No raw identifiers in MySQL; vault data encrypted per cell with key outside DB | `.env` compromise = full compromise → file permissions, no shell sharing |
| 4 | Google Sheet shared publicly by mistake (I) | Cells are ciphertext; useless without `FF_DATA_KEY` | Keep sharing restricted anyway |
| 5 | Forged / copied QR (S) | HMAC credential, server-side lookup by hash, revocation on regeneration/release, one attendance per session, photo confirmation by marshal | Screenshot sharing → marshal compares photo |
| 6 | Replay of scan confirm token (T/R) | Token bound to marshal, single use, 180 s TTL, unique attendance key | — |
| 7 | Malicious upload (T/E) | Magic bytes, re-encoding, PDF active-content rejection, encrypted storage, forced download, no execution path | No antivirus on shared hosting |
| 8 | CSV/Excel formula injection (T) | FormulaGuard on all exports | — |
| 9 | XSS (T/I) | Blade escaping, CSP nonce, no inline handlers | — |
| 10 | CSRF (T) | Laravel CSRF tokens, SameSite cookies | — |
| 11 | Result tampering (T/R) | Marshal submit + admin approve; corrections need reason, kept in history; audit log | DB-level tampering by host admin |
| 12 | Duplicate registration / race (T) | HMAC fingerprints + unique active keys + row locks | Verify on MySQL before go-live (tests run on SQLite) |
| 13 | DoS / brute force (D) | Rate limiters; shared hosting resource limits | Host-level DDoS out of scope |
| 14 | Backup theft (I) | Backups encrypted with file key, stored outside web root, `.htaccess` deny | Store downloaded copies encrypted |
| 15 | Key loss (D) | Offline key backup procedure | Without keys, data is unrecoverable by design |
| 16 | Repudiation by staff (R) | Audit log with actor, IP, UA for all sensitive actions | Append-only only at app level |
| 17 | Google token expiry (D) | Integration Health page, outbox retries, local encrypted fallback opt-in | OAuth app must be "In production" to avoid 7-day expiry |

## Out of scope / accepted
Compromise of the hosting provider, the organiser's Google account, or staff devices; nation-state attackers; physical venue security.
