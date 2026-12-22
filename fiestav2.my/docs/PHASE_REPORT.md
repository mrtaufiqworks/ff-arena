# Phase Report — Phases 1–8 (1.0.0-rc1)

Date: 2026-12-08

## Delivered
| Phase | Scope | Status |
|---|---|---|
| 1 | Foundation, security core, encryption, vault transports, outbox | Done |
| 2 | Authentication, MFA, RBAC, accounts, audit | Done |
| 3 | Public site, team registration, payments, schools | Done |
| 4 | Players, eligibility, squads, admin review | Done |
| 5 | Player Cards, QR credentials, check-in scanner, attendance | Done |
| 6 | Groups, fixtures, matches, results, standings, discipline, knockout | Done |
| 7 | Announcements, reports, refunds, withdrawals, data requests | Done |
| 8 | Retention purge, encrypted backup/restore, PWA, hardening, 22 docs, deployment templates | Done |

## Organiser decisions implemented (2026-12-08)
- Real dates: all event dates and the four registration windows are admin fields (Admin → Tournament Settings).
- Maximum teams: 32.
- Oldest birth year 2005; younger players allowed (no minimum age).
- Players under 17 must upload signed guardian consent (age configurable).
- School list: admin bulk entry (`NAME | CATEGORY | STATE`), CSV import, inline edit.
- Contact and payment details: admin fields (organiser, email, phone, WhatsApp, address, bank instructions) shown on the Contact page and to captains.

## Verification
137 automated tests, 1030 assertions, all passing; T001–T075 covered (T070 by 14-width browser automation). See TESTING_REPORT.md.

## Still required before go-live
See KNOWN_LIMITATIONS.md and ACCEPTANCE_CHECKLIST.md — mainly: real Google Sheets/Drive connection, production MySQL race checks, real phone camera test, SMTP test, organiser content (dates, schools, bank details, legal texts, guardian consent form template).
