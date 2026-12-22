# Admin User Guide (Super Admin / Admin)

Language toggle (EN/BM) and theme (light/dark/system) are in the header. Admin and Super Admin must use MFA. Sensitive actions ask you to **confirm access** (password or MFA code) — this is normal.

## Roles
| Role | Can |
|---|---|
| Super Admin | everything, incl. Users, Settings, Backups, Data Retention, Integration Health |
| Admin | reviews, competition, matchday, reports, announcements, refunds, data requests (per permissions) |
| Marshal | QR scanner, own attendance list, match reports |
| Captain | own team only |

## 1. Before registration opens
1. **Tournament Settings** — fill every section:
   - Event: name, date, start/end time, venue, fee.
   - Registration windows: TEAM, PLAYER, AMENDMENT, FINAL open/close (Malaysia time).
   - Squad & eligibility: min/max players (6/10), max imports (3), oldest birth year (2005), alumni birth year (2005), minimum match squad (5), max teams (32), guardian consent under 17.
   - Contact & payment: organiser name, email, phone, WhatsApp, address, bank/payment instructions (shown to captains).
   - Competition: points, tie-breaker order, match duration, interval, minimum rest, first kick-off, walkover score, penalties.
   - Discipline: red-card ban, yellow threshold and ban.
   - Privacy: public player names (off), card expiry hours, retention days.
2. **Schools** — paste the official list (`NAME | CATEGORY | STATE`, one per line) or import CSV. Edit names inline; deactivate instead of deleting.
3. **Users** — create Admin/Marshal accounts; each user receives their own login. Never share accounts.
4. **Integration Health** — all green (Sheets, Drive, outbox).
5. **Announcements** — publish (audience Public / Captains / Staff, EN + BM text).

## 2. During registration
- **Dashboard** shows counts and work queues.
- **Teams** → open a team → Approve / Request correction (with note) / Reject / Waitlist / Withdraw. Approval needs verified payment and free capacity.
- **Payments** → view receipt → Verify (enter amount actually received) or Reject with reason. Duplicate files/references are flagged automatically.
- **Players** → review eligibility result, photo, certificate, guardian consent → Approve / Correction / Reject. "Reveal" private details only when needed (audited).
- **Squads** → after captain final submission: Approve → **Lock**. Locking generates Player Cards + QR for all approved players.
- **School requests** (captain-proposed schools) → approve/reject in Schools.
- **Refunds** → record refund with amount, reason, private payee details and optional proof.

## 3. Player Cards
**Player Cards**: filter by team/status; download PDF; suspend/reactivate a card; **Regenerate QR** (old QR stops working immediately, e.g. when a card is shared or lost).

## 4. Competition
**Competition** page, top to bottom:
1. Courts — add/activate courts.
2. Groups — number of groups and qualifiers → **Random draw** (or assign manually) → Publish groups.
3. Fixtures — Generate group fixtures (round-robin, scheduled across courts with rest time) → review conflicts list → reschedule single matches if needed → Publish fixtures.
4. Knockout — when groups finish: Generate knockout from groups; after each round: Generate next round.

**Matches**: approve submitted results, record walkover (with reason), correct an approved result (reason required; history kept). Standings recalculate automatically.

**Discipline**: automatic suspensions from cards; add a manual record (e.g. misconduct) or void one with a reason.

## 5. Matchday
**Check-in**: create a session (name, opens/closes), activate it. Monitor live counts per team. Manual check-in (choose player + justification) and reversal (justification). **Emergency list PDF** for offline backup.

## 6. Reports
**Reports**: 14 reports — team registration, team payments, outstanding payments, player summary, category distribution, official squads, card collection, attendance, fixtures, results, standings, discipline, financial summary, audit summary — as CSV / PDF / print. "Include private data" (only player summary, official squads and attendance) requires re-confirmation and is logged — use only when necessary and delete files afterwards.

## 7. After the event
- Approve remaining results; final announcement.
- **Backups** → create full backup (include documents) → Download → store offline.
- **Data Requests** → answer captain requests (In progress / Completed / Rejected + response).
- **Data Retention** → when the retention date is reached: Preview → type `DELETE 2027` → Purge. Single players can be purged earlier by code.
- **Users** → suspend marshal accounts.

## 8. Audit Logs
Every sensitive action (approvals, reveals, exports, check-ins, result changes, purges, backups) is listed with who/when/IP. Use it to answer disputes.

## 9. Deleting a test or unwanted captain account completely
Use the server Terminal (Super Admin / technical lead only):
```bash
cd ~/fiestav2.my
php artisan ffarena:delete-captain captain@email.com           # dry run: shows what would be deleted
php artisan ffarena:delete-captain captain@email.com --force   # asks "yes" then deletes permanently
```
Deletes the captain account, team, logo, players, receipts, refunds, Player Cards/QR, attendance, consent records and every private file and Google Sheets row belonging to them. It refuses staff accounts and teams already placed in groups/fixtures/standings or match records. Encrypted backups made earlier still contain the data until deleted.
