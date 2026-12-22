# Business Rules — FUTSAL FIESTA 2027

All values marked ⚙ are edition settings editable in **Admin → Tournament Settings**; the default shown is what the system uses until the organiser saves a value. Rules are enforced server-side in `app/Services/**`; the UI only mirrors them.

## 1. Tournament
| Rule | Default |
|---|---|
| Edition / code prefix | 2027 / `FF27` |
| Event date, start/end time, venue ⚙ | 2027-06-05, 07:00–18:00, Arena@BBST Sepang (placeholder — set real values) |
| Timezone | Asia/Kuala_Lumpur (stored in UTC) |
| Maximum teams ⚙ | **32**; further approved teams go to the waiting list if enabled ⚙ |
| One team per school ⚙ | yes (`allow_multiple_teams_per_school = false`) |
| Registration fee ⚙ | RM 300.00 (integer cents) |

## 2. Registration windows ⚙
`TEAM`, `PLAYER`, `AMENDMENT`, `FINAL` — each has open/close date-time entered by the admin. Outside a window the matching captain action is refused with a bilingual message; admins can still act.

## 3. Teams
- Name: uppercase, normalised, unique per edition (case/space/punctuation-insensitive), max 40 chars ⚙.
- School from the official list (Admin → Schools, bulk paste or CSV). A captain may request a missing school; admin approves/rejects.
- Logo: PNG/JPEG/WebP, magic-byte checked, re-encoded, cropped square.
- Status flow: `DRAFT → SUBMITTED → UNDER_REVIEW → (CORRECTION_REQUIRED ↔ SUBMITTED) → APPROVED / REJECTED / WAITLISTED`; an admin may later set `WITHDRAWN` or `DISQUALIFIED`.
- Approval requires verified payment ≥ fee and capacity available.

## 4. Payments
- Multiple receipts per team; amounts in integer cents.
- Duplicate receipt file (HMAC of content) is blocked; duplicate transaction reference is flagged and blocked from verification.
- Derived status: `UNPAID`, `PENDING_VERIFICATION`, `PARTIALLY_PAID`, `VERIFIED`, `OVERPAID`, `REFUNDED`.
- Refunds (Admin → Refunds) are recorded by an admin with amount, reason, optional proof file and private payee details (vault only); the total refunded cannot exceed the verified amount; a full refund sets the team payment status to `REFUNDED`.
- Bank/payment instructions shown to captains come from the ⚙ `bank_details` field.

## 5. Players and eligibility
| Rule | Default |
|---|---|
| Squad size | min 6, max 10 |
| Oldest allowed birth year | **2005** (born 2004 or earlier → NOT ELIGIBLE) |
| Younger players | allowed — no minimum age ⚙ (`min_import_age = null`) |
| Category choice | born **2005** → captain chooses ALUMNI or IMPORT; born **2006 or later** → IMPORT automatically |
| ALUMNI | born 2005, from the represented school (recorded automatically) |
| IMPORT | max **3** per squad; original school name typed by the captain in CAPITALS (not chosen from the list) |
| Required fields | all fields are required for ALUMNI **and** IMPORT (incl. SPM candidate no., exam year and SPM certificate) except the AWAY jersey; guardian consent additionally for under-17 |
| SPM duplicates | the same SPM number + exam year cannot be used twice in an edition (any category) |
| Imports on court | 2 (warning only unless `enforce_max_imports_on_court` ⚙) |
| Guardian consent ⚙ | required for players **under 17** on the event date (signed consent PDF/image upload); player cannot be approved without it |
| Identity | MyKad validated (date, state code, length; leading zeros kept); one active registration per identity per edition (HMAC fingerprint + unique active key) |
| SPM | one active alumni registration per SPM candidate no. |
| Jerseys | HOME number required, unique in team; AWAY optional, effective AWAY = HOME when blank, unique in team |
| Names | uppercase; legitimate symbols kept (`@`, `'`, `-`, `/`, `.`) |
| Phone | Malaysian formats normalised to `+60…`; email syntax + optional DNS check |

Player status: `DRAFT/PENDING_SYNC → SUBMITTED → UNDER_REVIEW → APPROVED / CORRECTION_REQUIRED / REJECTED`; later `RELEASED`, `SUSPENDED` or `DISQUALIFIED`. Approval is blocked while vault sync is pending.

## 6. Squad
- Final submission requires: size within limits, all players submitted, guardian/certificate documents present, regulations accepted.
- Admin: approve → **lock**. Locking issues Player Cards and QR credentials for all approved players.
- Amendments after lock only via the AMENDMENT window and admin approval; a released player's card and QR are revoked immediately.

## 7. Player Cards and QR
- Card shows photo, name, team, school, category, birth year, HOME/AWAY numbers, player code, QR.
- QR value `FFQ1-<base64url HMAC>`; only its SHA-256 is stored. Regenerating revokes the previous QR.
- Card status: `PENDING`, `ACTIVE`, `SUSPENDED`, `REVOKED`, `EXPIRED`. Cards expire ⚙ 24 h after the event end.

## 8. Matchday check-in
- Only during an active check-in session (Admin → Check-in).
- Scan → server validation → marshal confirms on screen (photo comparison) → attendance recorded once (unique active key).
- Manual check-in (lost phone/card) requires a written justification and is audited; reversal also requires justification.
- Match squads (named by the captain per match) must have between ⚙ 5 (`min_matchday_attendance`) and ⚙ 10 (`match_squad_max`) eligible players: approved, not suspended, card active.

## 9. Competition
- Groups: admin sets number of groups/qualifiers; random draw (CSPRNG) or manual; publish toggle.
- Fixtures: round-robin per group, greedy scheduling onto active courts with ⚙ 20-min matches, 5-min interval, **15-min minimum rest** per team, first kick-off 08:00. Conflicts are reported; reschedule checks court and team clashes.
- Points ⚙ W3 / D1 / L0.
- Tie-breakers ⚙ (ordered): points → goal difference → goals for → head-to-head (mini-league among tied teams, recursive) → fair-play points → drawing of lots (deterministic HMAC, audited).
- Results: marshal submits → admin approves. Corrections after approval keep history (`match_result_history`) with reason.
- Walkover ⚙ 3–0. Knockout draws decided by penalties ⚙.
- Knockout bracket generated from group qualifiers; next round generated from winners.

## 10. Discipline ⚙
- Red card → suspended for the next **1** match.
- **2** yellow cards (accumulated) → suspended **1** match.
- Suspended players are rejected at the scanner and cannot be named in a match squad. Admin can add/void manual records with reasons.

## 11. Privacy and retention ⚙
- Personal data stays in the vault; MySQL holds fingerprints, masked last-4, operational data.
- Personal data is purged **180 days** after the event (`ffarena:retention --execute` or Admin → Privacy), keeping anonymised results.
- Data subject requests (access/correction/deletion) tracked in Admin → Data Requests.
