# Changelog

All dates 2026-12-08 (build environment). Versioning: `1.0.0-rc1` = feature-complete release candidate pending go-live verification.

## 1.0.0-rc1 — Phases 5–8
### Added
- **Organiser decisions**: max teams 32; oldest birth year 2005 with no minimum age; guardian consent required for players under 17 (configurable age); admin-editable registration window dates, contact details (organiser, email, phone, WhatsApp, address), bank/payment instructions; bulk school list entry (`NAME | CATEGORY | STATE`) and inline edit.
- **Player Cards & QR** (Phase 5): cards issued on squad lock; HMAC QR credentials (hash-only storage), regeneration revokes, suspend/reactivate, automatic expiry; PDF and PNG cards with bundled fonts; captain card download.
- **Check-in** (Phase 5): marshal PWA scanner (jsQR / BarcodeDetector), two-step scan → confirm with photo, sessions, manual check-in and reversal with justification, emergency list PDF, attendance views.
- **Competition** (Phase 6): courts, groups with CSPRNG draw or manual assignment, round-robin fixtures with court/rest-time scheduler and conflict detection, rescheduling, publish toggles, captain match squads, marshal event entry (goals/cards) and result submission, admin approval/walkover/correction with history, standings with configurable points and recursive tie-breakers (head-to-head mini-league, fair play, audited drawing of lots), knockout generation.
- **Discipline** (Phase 6): automatic red-card and yellow-accumulation suspensions enforced at scanner and squad selection; manual records and voiding.
- **Operations** (Phase 7): announcements admin (EN/BM, audiences), 14 reports (CSV with formula guard, PDF, print; private columns gated), refunds, team withdrawal, captain data requests and admin handling, notifications.
- **Privacy & backups** (Phase 8): retention preview/purge across MySQL, Sheets and Drive via outbox; per-player purge; encrypted backups (DB + vault + optional documents, manifest hashes), verify/download/delete UI, CLI restore in FK order; scheduler entries.
- **PWA**: manifest, icons, service worker caching static assets only, offline page.
- **Hardening**: `.htaccess` denies dotfiles/backups/logs and forces HTTPS; local disk no longer served.
- **Docs**: full set of 22 documents, deployment templates (`deploy/`).
- **Tests**: 39 new tests (137 total, 1030 assertions) incl. real QR decoding and backup/restore round-trip.

### Fixed
- Restore failed on foreign keys → dependency-ordered restore.
- Horizontal overflow on public standings (≤480 px), announcements (320 px), admin settings windows (768–1024 px).

## 0.4.0 — Phases 1–4
Foundation, authentication with MFA, RBAC, encrypted vaults with outbox, team/payment/player/squad registration, admin portal, public website, EN/BM, themes. 98 tests.
