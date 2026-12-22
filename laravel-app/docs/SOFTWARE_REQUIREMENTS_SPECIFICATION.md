# Software Requirements Specification — FF ARENA (FUTSAL FIESTA 2027)

Version 1.0 (as built, 2026-12-08). Derived from the FF ARENA master specification and the organiser decisions of 2026-12-08.

## 1. Purpose and scope
A web system for the organising committee to run FUTSAL FIESTA 2027: public information, captain self-service registration, admin review, accreditation with QR check-in, competition management and reporting, while keeping personal data of (mostly young) players encrypted outside the operational database. Runs on Namecheap shared hosting at no additional cost.

## 2. Users
Public visitors · Team Captains · Marshals · Admins · Super Admins (see ADMIN_USER_GUIDE for permissions).

## 3. Constraints
C1 PHP 8.3+, MySQL, cPanel cron every 5 min, no daemons/Node at runtime. C2 Zero additional paid services (Google free tier). C3 No raw MyKad/names/emails/phones/SPM numbers in MySQL. C4 Separate HMAC keys per purpose; AES-256-GCM application-level encryption. C5 Bilingual EN/BM, light/dark. C6 Synthetic test data only. C7 No fake features: anything not implemented is stated in KNOWN_LIMITATIONS.

## 4. Functional requirements
| ID | Requirement |
|---|---|
| FR-01 | Public site: home, about, tournament info, registration info, teams, groups, fixtures, results, standings, rules, announcements, FAQ, contact (admin-editable contact details), privacy, terms |
| FR-02 | Captain account: register, verify email, login, password reset/change, notifications |
| FR-03 | Staff accounts with roles/permissions; MFA mandatory for Admin/Super Admin; step-up re-auth for sensitive actions |
| FR-04 | Tournament settings editable by admin: dates, venue, fee, windows, limits (max 32 teams), eligibility years, guardian rule, contact, bank details, competition and discipline rules, retention |
| FR-05 | School master list with bulk entry/CSV and captain school requests |
| FR-06 | Team registration within TEAM window; unique normalised name; logo; capacity + waiting list; review workflow |
| FR-07 | Payments: multiple receipts, duplicate detection, verification, derived payment status; refunds |
| FR-08 | Player registration within PLAYER window with field validation (MyKad, names, phone, email, SPM, jerseys, photo, certificate) |
| FR-09 | Eligibility engine: oldest birth year 2005; ALUMNI (2005 + same school + SPM proof); IMPORT (max 3); squad 6–10; no minimum age |
| FR-10 | Guardian consent upload required for players under 17 (configurable) |
| FR-11 | Duplicate prevention: identity, SPM, jersey HOME/AWAY effective numbers — enforced in DB |
| FR-12 | Squad final submission, admin approve, lock; amendments; release |
| FR-13 | Player Cards (PDF/PNG) with QR issued on lock; regenerate/suspend/revoke/expire |
| FR-14 | QR check-in: scan, validate, photo confirm, single attendance, manual/reverse with justification, sessions, emergency list |
| FR-15 | Groups, draw, fixtures with courts and rest time, conflicts, reschedule, publish |
| FR-16 | Match squads, events (goals/cards), result submission, approval, walkover, correction with history |
| FR-17 | Standings with configurable points and ordered tie-breakers incl. head-to-head and drawing of lots |
| FR-18 | Knockout generation from groups and subsequent rounds |
| FR-19 | Discipline: automatic suspensions; manual records; enforcement at scanner/squad |
| FR-20 | Announcements (EN/BM, audiences) |
| FR-21 | Reports (CSV/PDF/print), private columns gated and audited, formula-injection safe |
| FR-22 | Privacy: masked display, audited reveal, data subject requests, retention purge across all stores |
| FR-23 | Encrypted backups, verify, download, restore |
| FR-24 | Google Sheets data vault and Google Drive document vault with outbox retries and health page; local encrypted fallback by explicit opt-in |
| FR-25 | Audit log of sensitive actions; security events |
| FR-26 | PWA install, offline page without caching private data |

## 5. Non-functional requirements
| ID | Requirement |
|---|---|
| NFR-01 Security | OWASP-style controls: CSRF, XSS escaping + CSP nonce, SQL parameterisation, IDOR policies, rate limits, upload inspection, secure cookies, HSTS after HTTPS |
| NFR-02 Privacy | Data minimisation, encryption at application level, retention |
| NFR-03 Usability | Responsive 320–1920 px; accessible labels, focus states, contrast in both themes |
| NFR-04 Localisation | Full EN/BM parity |
| NFR-05 Reliability | Transactional outbox; idempotent retries; backups; matchday paper fallback |
| NFR-06 Performance | ≤ 32 teams / ~320 players / one matchday on shared hosting |
| NFR-07 Maintainability | Thin controllers, services, enums, documented rules, automated tests |
| NFR-08 Cost | No paid services |

## 6. Acceptance
Spec tests T001–T075 (TESTING_REPORT) and ACCEPTANCE_CHECKLIST on the production host.
