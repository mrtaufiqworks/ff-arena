# Acceptance Checklist

Tick each item on the **production** host with synthetic data, sign and date. Items marked ✅ were verified in the build environment (2026-12-08).

## A. Build verification (done)
- [x] ✅ 137 automated tests pass (1030 assertions) — `docs/TESTING_REPORT.md`
- [x] ✅ T001–T075 covered (T070 via 14-width browser automation)
- [x] ✅ EN/BM key parity; light/dark themes
- [x] ✅ Card QR decodes with an independent decoder
- [x] ✅ Backup → restore round trip
- [x] ✅ No `.env`, keys, real personal data or local vault files in the delivered package

## B. Deployment (organiser / technical lead)
- [ ] PHP 8.3+ and extensions; HTTPS + AutoSSL; `FF_HSTS=true`
- [ ] Project outside `public_html`; `.env` chmod 600; `APP_DEBUG=false`
- [ ] Keys backed up offline (two people know where)
- [ ] `/.env`, `/composer.json`, `/storage/logs/laravel.log`, `/storage/app/backups/` blocked
- [ ] Cron running (Integration Health shows recent sync)
- [ ] `ffarena:vault-init` and `ffarena:health` OK on real Google
- [ ] Drive connected; consent screen "In production"
- [ ] Test email received (verification + password reset)

## C. Functional on production (synthetic data)
- [ ] Captain registers, verifies email, creates team, uploads receipt
- [ ] Admin verifies payment, approves team
- [ ] Captain adds 6 players incl. 1 alumni (2005 + certificate), 1 import, 1 under-17 with guardian consent; ineligible 2004 player rejected
- [ ] Data appears in Google Sheet as ciphertext only; documents in Drive as encrypted blobs
- [ ] Final squad submitted → approved → locked → cards generated
- [ ] Card PDF prints correctly (A4) and QR scans on an Android and an iPhone
- [ ] Two marshals scanning the same card simultaneously → only one attendance
- [ ] Suspended player rejected at scanner
- [ ] Groups drawn, fixtures generated, one result submitted and approved, standings update
- [ ] Reports download (CSV opens in Excel without formulas executing)
- [ ] Backup created, verified, downloaded; restore tested on staging
- [ ] Test data purged (Admin → Data Retention / player purge)

## D. Organiser content
- [ ] Settings complete (dates, windows, fee, contact, bank details, rules)
- [ ] School list loaded
- [ ] Privacy Policy, Terms, Rules, FAQ reviewed in EN and BM
- [ ] Guardian consent form template published to captains
- [ ] Marshal briefing done (MARSHAL_USER_GUIDE, MATCHDAY_CONTINGENCY_PLAN)

Signed: ____________________ (Technical lead)   Date: __________

Signed: ____________________ (Tournament director)   Date: __________
