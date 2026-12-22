# Testing Report

Date: 2026-12-08 · Environment: PHP 8.3, Laravel 13.45, SQLite in-memory, in-memory vault doubles (`APP_ENV=testing`), Chromium (Playwright) for UI checks.

## 1. Summary (actually executed)
| Suite | Result |
|---|---|
| `php artisan test` | **137 passed, 0 failed, 1030 assertions** (≈15 s) |
| Spec cases T001–T075 | 74 automated + T070 by browser automation |
| Responsive check (14 widths × public, captain, marshal, admin pages) | 0 horizontal-overflow issues after fixes (3 found and fixed in this phase) |
| QR decodability | Card QR images decoded by an independent decoder (jsQR, `tests/Support/decode-qr.mjs`) inside T043 |

Command to reproduce: `php artisan test` (needs `npm ci` once for the QR decoder test).

## 2. Spec test cases
| ID | Case | Status |
|---|---|---|
| T001 | valid 2005 alumni | Automated — PASS |
| T002 | 2004 born rejected | Automated — PASS |
| T003 | 2006 alumni request rejected | Automated — PASS |
| T004 | 2006 as import | Automated — PASS |
| T005 | 3 imports accepted | Automated — PASS |
| T006 | 4th import rejected | Automated — PASS |
| T007 | 10 players accepted | Automated — PASS |
| T008 | 11th rejected | Automated — PASS |
| T009 | final submit with 5 blocked | Automated — PASS |
| T010 | 6 eligible → submit/approve/lock | Automated — PASS |
| T011 | duplicate MyKad same team | Automated — PASS |
| T012 | duplicate MyKad across teams (no leak) | Automated — PASS |
| T013 | DB blocks simultaneous duplicate | Automated — PASS |
| T014 | invalid MyKad date | Automated — PASS |
| T015 | invalid length no truncation | Automated — PASS |
| T016 | leading zeros | Automated — PASS |
| T017 | name symbols | Automated — PASS |
| T018 | uppercase | Automated — PASS |
| T019 | phone formats | Automated — PASS |
| T020 | email syntax | Automated — PASS |
| T021 | duplicate SPM | Automated — PASS |
| T022 | SPM reuse across years | Automated — PASS |
| T023 | alumni certificate required | Automated — PASS |
| T024 | import SPM optional | Automated — PASS |
| T025 | photo required | Automated — PASS |
| T026 | jersey 0 | Automated — PASS |
| T027 | jersey 99 | Automated — PASS |
| T028 | jersey invalid | Automated — PASS |
| T029 | jersey non-numeric | Automated — PASS |
| T030 | jersey range | Automated — PASS |
| T031 | 01 = 1 duplicate | Automated — PASS |
| T032 | effective AWAY duplicate | Automated — PASS |
| T033 | swapped HOME/AWAY ok | Automated — PASS |
| T034 | AWAY falls back to HOME | Automated — PASS |
| T035 | fallback conflict | Automated — PASS |
| T036 | multiple receipts | Automated — PASS |
| T037 | exact total | Automated — PASS |
| T038 | partial/over payment | Automated — PASS |
| T039 | duplicate receipt/ref | Automated — PASS |
| T040 | players before team approval blocked | Automated — PASS |
| T041 | outside window blocked | Automated — PASS |
| T042 | edit after lock blocked | Automated — PASS |
| T043 | real scannable QR, no PII | Automated — PASS |
| T044 | regeneration revokes | Automated — PASS |
| T045 | expired rejected | Automated — PASS |
| T046 | unauthorised scanner | Automated — PASS |
| T047 | scan alone ≠ attendance | Automated — PASS |
| T048 | duplicate attendance | Automated — PASS |
| T049 | simultaneous attendance (DB) | Automated — PASS |
| T050 | unapproved cannot check in | Automated — PASS |
| T051 | suspended cannot check in | Automated — PASS |
| T052 | captain IDOR | Automated — PASS |
| T053 | marshal cannot open certificates/admin | Automated — PASS |
| T054 | unauthorised document download | Automated — PASS |
| T055 | malicious uploads | Automated — PASS |
| T056 | CSRF | Automated — PASS |
| T057 | HTML encoding | Automated — PASS |
| T058 | SQL injection inert | Automated — PASS |
| T059 | mass assignment | Automated — PASS |
| T060 | login rate limit | Automated — PASS |
| T061 | failed sync blocks approval | Automated — PASS |
| T062 | retries no duplicates | Automated — PASS |
| T063 | retry recovers | Automated — PASS |
| T064 | sensitive files outside public | Automated — PASS |
| T065 | no private data in public pages | Automated — PASS |
| T066 | EN keys | Automated — PASS |
| T067 | BM keys parity | Automated — PASS |
| T068 | light/dark | Automated — PASS |
| T069 | theme persisted | Automated — PASS |
| T070 | responsive widths | Verified by browser automation (Playwright/Chromium) at 14 widths — see §3; not part of `php artisan test` |
| T071 | fixture conflicts | Automated — PASS |
| T072 | standings & tie-breakers | Automated — PASS |
| T073 | unauthorised result change | Automated — PASS |
| T074 | CSV safe/redacted | Automated — PASS |
| T075 | backup/restore round trip | Automated — PASS |

## 3. Responsive check (T070)
Widths: 320, 360, 375, 390, 412, 428, 480, 600, 768, 820, 1024, 1280, 1440, 1920 px. Pages: public (home, teams, announcements, fixtures, standings, info pages, login, register), captain (dashboard, cards, matches, attendance), marshal (dashboard, scanner, matches), admin (all 20 list pages). Criterion: `document.documentElement.scrollWidth − innerWidth ≤ 1`.
Issues found and fixed: public standings table at ≤480 px (grid child min-width), announcements at 320 px (long words), admin settings registration-window grid at 768–1024 px (datetime inputs). Re-run: 0 issues.

## 4. What these tests do NOT prove
- Tests use SQLite and in-memory vault doubles. **Google Sheets/Drive adapters have not been exercised against a real Google account** here (no credentials). Run `php artisan ffarena:vault-init` and `php artisan ffarena:health` on the server and do one full registration end-to-end before go-live.
- True parallel race behaviour depends on MySQL unique indexes/row locks; tests simulate it serially. Repeat T013/T049 on the production MySQL (two browsers, same submission).
- No load/performance test; no penetration test; no accessibility audit with assistive technology (semantic markup, labels and contrast were applied but not externally audited).
- Real phone cameras (iOS Safari / Android Chrome) were not tested here; scanner logic was tested with decoded values. Test on actual marshal phones at the venue lighting.
- Email delivery uses the hosting SMTP — verify with a real mailbox.

## 5. Full test list
```
PASS  Tests\Unit\CryptoTest
✓ aead round trip and unique nonces
✓ tampering and wrong aad are detected
✓ fingerprints are keyed and purpose separated
✓ key rotation reads old ciphertext
PASS  Tests\Unit\NormalizerTest
✓ t014 rejects invalid mykad date
✓ t015 rejects invalid length without truncation
✓ t016 preserves leading zeros and formats
✓ accepts pasted numbers with separators
✓ century is not silently assumed
✓ rejects future birth dates
✓ t017 t018 names keep legitimate symbols and uppercase
✓ t019 phone formatting with data set #0
✓ t019 phone formatting with data set #1
✓ t019 phone formatting with data set #2
✓ t019 phone formatting with data set #3
✓ t019 phone formatting with data set #4
✓ t019 phone formatting with data set #5
✓ t019 phone formatting with data set #6
✓ t019 phone formatting with data set #7
✓ t019 phone formatting with data set #8
✓ t019 phone formatting with data set #9
✓ t019 phone formatting with data set #10
✓ t020 email syntax
✓ t026 to t030 jersey numbers
✓ spm and team names
✓ t074 formula injection is neutralised
✓ money uses integer cents
PASS  Tests\Feature\AccreditationTest
✓ t043 generates a real scannable qr code without personal data
✓ card downloads are authenticated and watermarked before lock
✓ bulk card pdf for locked squad
✓ t044 regeneration revokes previous credential
✓ t045 expired credentials are rejected
✓ t046 unauthorised scanner access is rejected
✓ t047 scanning alone never records attendance
✓ t048 duplicate attendance is prevented
✓ t049 simultaneous attendance is blocked by the database
✓ t050 unapproved players cannot check in
✓ t051 suspended players cannot check in
✓ scan requires an open checkin session
✓ random and forged credentials are invalid
✓ attendance reversal requires reason and allows recheck
✓ released player loses credential
✓ marshal cannot see private fields or documents
PASS  Tests\Feature\AuthenticationTest
✓ captain registration stores no raw email and sends verification
✓ registration does not reveal existing accounts
✓ login uses email fingerprint and generic errors
✓ unverified captain is held at verification
✓ email verification token is single use
✓ password reset flow revokes sessions
✓ t060 login is rate limited
✓ admin must enrol and pass mfa
✓ no public registration for staff roles
✓ revoked sessions are logged out
✓ idle sessions expire
PASS  Tests\Feature\CompetitionTest
✓ round robin pairs every team once
✓ random draw balances groups and fixtures respect rest and courts
✓ t071 fixture conflict detection
✓ t072 standings recalculate with tie breakers
✓ head to head breaks ties before goal difference when configured
✓ t073 unauthorised result modification is rejected
✓ knockout generation penalties and progression
✓ red card creates automatic suspension served by next match
✓ match squad requires checked in players and limits
PASS  Tests\Feature\IntegrationSyncTest
✓ t061 t063 failed sync blocks approval then retry recovers
✓ t062 retries do not duplicate vault records
✓ exhausted jobs are marked failed and visible
✓ local encrypted vault round trip
PASS  Tests\Feature\LocalizationTest
✓ t066 t067 english and malay have identical keys
✓ pages render in both languages
✓ t068 t069 theme preference is applied
PASS  Tests\Feature\OperationsTest
✓ organiser decisions are the defaults
✓ players under 17 need guardian consent and 16 year olds are allowed
✓ admin saves contact details windows and policies
✓ bulk school entry
✓ t074 csv exports are safe and redacted by default
✓ private exports need permission and step up auth
✓ every report renders in every format
✓ refunds are recorded and capped
✓ data requests flow
✓ retention purge removes personal data from every store
✓ t075 backup and restore round trip
✓ backup admin pages require super admin and reauth
✓ service worker never caches private routes
PASS  Tests\Feature\PageRenderTest
✓ all get pages render for each role and language
PASS  Tests\Feature\PlayerRegistrationTest
✓ t001 registers a valid 2005 alumni player
✓ t002 rejects a 2004 born player
✓ t003 rejects 2006 born player requesting alumni
✓ t004 accepts 2006 born player as import even from represented schoo… 0.05s
✓ classification examples from the brief
✓ t005 t006 accepts three imports and rejects the fourth
✓ t007 t008 accepts ten and rejects the eleventh
✓ t011 rejects duplicate mykad in same team
✓ t012 rejects duplicate mykad across teams without revealing the tea… 0.07s
✓ t013 database rejects simultaneous duplicate registration
✓ t021 rejects duplicate alumni spm numbers
✓ t022 accepts candidate number reuse across exam years
✓ t023 requires spm certificate for alumni
✓ t024 spm documents optional for imports
✓ t025 requires passport photo
✓ t026 t027 accepts 0 and 99
✓ t028 to t030 rejects invalid jerseys
✓ t031 rejects duplicate home numbers treating 01 as 1
✓ t032 rejects duplicate effective away numbers
✓ t033 accepts swapped home and away numbers
✓ t034 t035 away falls back to home and conflicts are detected
✓ t040 blocks player registration before team approval
✓ t041 blocks registration outside window
✓ t042 prevents editing after squad lock
✓ released player frees identity and jersey
✓ eligibility endpoint requires auth and returns minimum information
✓ captain can register a player through http
PASS  Tests\Feature\SecurityTest
✓ t052 captain cannot access another teams records
✓ t053 marshal cannot open private certificates or admin
✓ t054 unauthorised document downloads are rejected
✓ t055 rejects malicious uploads
✓ images are re encoded without metadata
✓ t056 csrf protection is enforced
✓ t057 output is html encoded
✓ t058 sql injection payloads are inert
✓ t059 mass assignment cannot change status
✓ t065 private data not exposed in public pages or api
✓ security headers are present
✓ audit logs are append only and redacted
✓ t064 sensitive files are outside the public directory
PASS  Tests\Feature\SquadWorkflowTest
✓ t009 prevents final submission with five players
✓ t010 accepts final submission with six eligible players then approv… 0.16s
✓ final submission requires regulations and open window
PASS  Tests\Feature\TeamAndPaymentTest
✓ team name is uppercased and unique after normalisation
✓ a captain manages only one team
✓ team registration closed outside window
✓ submission requires a receipt
✓ t036 t037 t038 multiple receipts and exact totals
✓ overpayment is flagged
✓ t039 duplicate receipt files and references are blocked
✓ verified receipts cannot be removed by captain
✓ capacity moves new teams to waitlist
✓ full http team registration flow
```
