# Known Limitations (1.0.0-rc1)

## Not verified in this build environment
- **Google Sheets / Drive adapters have not run against a real Google account** (no credentials available). They follow the documented REST APIs and are covered by fake-transport tests only. Verify with `ffarena:vault-init`, `ffarena:health` and a full test registration on the server.
- **Production MySQL** not used here; tests run on SQLite. Unique-index/row-lock race protection must be re-checked on MySQL (two browsers submitting the same player/check-in simultaneously).
- **Real phone cameras** (iOS Safari, Android Chrome) not tested; scanner logic tested with decoded QR values. Test at the venue under real lighting.
- **Email delivery** through Namecheap SMTP not tested.
- No load test, penetration test, or formal accessibility audit.

## Design limits (shared hosting, zero cost)
- No antivirus scanning of uploads; compensating controls: magic bytes, re-encoding, PDF active-content rejection, encrypted storage, forced download.
- Audit log is append-only at application level only; a DB user with DELETE privilege can alter it.
- Scheduler granularity is 5 minutes (cron); outbox retries and card expiry are not instant.
- Scanner needs network; there is no offline check-in queue (by design, to avoid storing personal data on devices). Use the emergency list PDF and paper fallback.
- Google Sheets quota (~300 req/min/project) bounds throughput; fine for 32 teams × 10 players.
- Fixture scheduler is greedy (not an optimal solver); review the conflict list and reschedule manually if needed.
- Knockout generation takes the top N of every group (N = group qualifiers), seeds them by finishing position then points/GD/GF, pairs best vs worst while avoiding same-group pairings where possible, and supports an optional third-place match. The total qualifiers must equal the chosen stage size (e.g. 16 for round of 16); "best third-placed" selection and double elimination are not implemented.
- Drawing of lots is deterministic HMAC (reproducible and audited) rather than a physical draw; organisers may override by manual result correction if rules require a physical draw.
- Backups contain encrypted vault rows; restoring to a different Google spreadsheet requires the same keys and re-running `vault-init`.
- Key rotation for fingerprint keys requires a custom migration (decrypt vault, recompute fingerprints).

## Organiser inputs still required
- Real event date/time/venue, registration window dates, fee, contact details, bank/payment instructions (Admin → Settings).
- Official school list (Admin → Schools).
- Guardian consent form template (PDF) for captains to print — the system accepts the signed upload but does not supply the legal wording.
- Final Privacy Policy, Terms and Rules text reviewed by the committee (and legal adviser if available).
