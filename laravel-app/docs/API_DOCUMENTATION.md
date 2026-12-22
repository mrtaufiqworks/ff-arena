# API & Route Documentation

FF ARENA is a server-rendered web application. There is **no public JSON API** and no endpoint returns raw personal data to unauthenticated callers. All routes below are HTML routes protected by session authentication and CSRF, except two same-origin JSON endpoints used by the Marshal scanner.

## Conventions

- State-changing requests use POST/PUT/PATCH/DELETE with a CSRF token (`_token` field or `X-CSRF-TOKEN` header).
- Authorisation is layered: `role:`/`permission:` middleware on the route **and** object-level Policies/Service checks (a Captain only reaches their own team; a Marshal only check-in and match-report functions).
- `reauth` = recent password confirmation required (sensitive admin actions such as unmasking, exports with private data, backups, purge).
- MFA (TOTP) is enforced for Super Admin and Admin accounts by `AccountGuard`.
- `throttle:*` limiters: login, registration, uploads, MFA, QR scan, exports.
- Private documents are only served through `GET /documents/{id}` after a policy check and an audit-log entry, with `Cache-Control: no-store` and forced download for PDFs.

## JSON endpoints (Marshal scanner)

### `POST /marshal/scan`  (permission `checkin.scan`, throttle `qr`)

Request: `credential` (string, max 120 — the decoded `FFQ1-…` QR value).

Success `200`:
```json
{"ok": true, "code": "valid", "message": "...", "token": "<40 chars, valid 180 s, bound to this marshal>",
 "player": {"id": "...", "code": "FF27-P-0001", "name": "...", "team": "...", "school": "...", "category": "...",
            "birth_year": 2005, "home": "7", "away": "7", "status": "...", "photo_url": "/documents/..."}}
```
Already checked in: `{"ok": false, "code": "already", "player": {...}}`.

Rejection: `{"ok": false, "code": "<code>", "message": "..."}` where code is one of `unauthorised`, `no_session`, `invalid`, `revoked`, `expired`, `card_suspended`, `player_suspended`, `player_disqualified`, `player_not_approved`, `team_not_approved`, `squad_not_locked`. Invalid credentials never reveal whether a player exists.

### `POST /marshal/checkin/confirm`

Request: `token` (exactly 40 chars, from a successful scan by the same user). Response `{"ok": true, "message": "Checked in at HH:MM"}`; a reused/expired token or a duplicate attendance returns a validation error. Duplicate attendance is also blocked by the `attendance.active_key` unique index.

## Console commands

| Command | Purpose |
|---|---|
| `ffarena:generate-keys` | Print fresh 256-bit keys (data, file, fingerprints, QR) to paste into `.env` |
| `ffarena:create-super-admin` | Interactive first Super Admin |
| `ffarena:vault-init` | Create/verify Google Sheets tabs and headers |
| `ffarena:sync --budget=50` | Process the integration outbox |
| `ffarena:health` | Check keys, DB, vault drivers, Google connectivity |
| `ffarena:expire-credentials` | Expire Player Cards / QR after the event window |
| `ffarena:backup [--no-documents]` | Encrypted backup to `storage/app/backups` |
| `ffarena:restore {file} [--verify-only] [--skip-vault] [--skip-documents] --force` | Verify or restore an encrypted backup (restore is destructive) |
| `ffarena:retention [--execute]` | Retention report; `--execute` purges expired personal data |


## Route catalogue (167 routes)

### account

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/account` | account | auth |
| POST | `/account/notifications/read` | account.notifications.read | auth |
| POST | `/account/password` | account.password | auth |

### admin

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/admin` | admin.dashboard | auth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/announcements` | admin.announcements.index | auth, permission:announcements.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/announcements` | admin.announcements.store | auth, permission:announcements.manage, role:ADMIN,SUPER_ADMIN |
| PUT | `/admin/announcements/{announcement}` | admin.announcements.update | auth, permission:announcements.manage, role:ADMIN,SUPER_ADMIN |
| DELETE | `/admin/announcements/{announcement}` | admin.announcements.destroy | auth, permission:announcements.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/announcements/{announcement}/publish` | admin.announcements.publish | auth, permission:announcements.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/audit` | admin.audit | auth, permission:audit.view, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/backups` | admin.backups.index | auth, permission:backups.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/backups` | admin.backups.store | auth, permission:backups.manage, reauth, role:ADMIN,SUPER_ADMIN |
| DELETE | `/admin/backups/{backup}` | admin.backups.destroy | auth, permission:backups.manage, reauth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/backups/{backup}/download` | admin.backups.download | auth, permission:backups.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/backups/{backup}/verify` | admin.backups.verify | auth, permission:backups.manage, reauth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/cards` | admin.cards.index | auth, permission:cards.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/cards/player/{player}.png` | admin.cards.image | auth, permission:cards.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/cards/team/{team}.pdf` | admin.cards.team_pdf | auth, permission:cards.manage, role:ADMIN,SUPER_ADMIN, throttle:exports |
| POST | `/admin/cards/team/{team}/activate` | admin.cards.activate | auth, permission:cards.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/cards/{card}/regenerate` | admin.cards.regenerate | auth, permission:cards.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/cards/{card}/status` | admin.cards.status | auth, permission:cards.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/checkin` | admin.checkin.index | auth, permission:attendance.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/checkin/emergency-list.pdf` | admin.checkin.emergency | auth, permission:attendance.manage, reauth, role:ADMIN,SUPER_ADMIN, throttle:exports |
| POST | `/admin/checkin/manual` | admin.checkin.manual | auth, permission:attendance.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/checkin/sessions` | admin.checkin.sessions.store | auth, permission:attendance.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/checkin/sessions/{session}/toggle` | admin.checkin.sessions.toggle | auth, permission:attendance.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/checkin/{attendance}/reverse` | admin.checkin.reverse | auth, permission:attendance.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/competition` | admin.competition | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/courts` | admin.competition.courts.store | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/courts/{court}/toggle` | admin.competition.courts.toggle | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/draw/manual` | admin.competition.draw.manual | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/draw/random` | admin.competition.draw.random | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/fixtures/clear` | admin.competition.fixtures.clear | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/fixtures/generate` | admin.competition.fixtures.generate | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/fixtures/publish` | admin.competition.fixtures.publish | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/groups` | admin.competition.groups.create | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/groups/publish` | admin.competition.groups.publish | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/knockout` | admin.competition.knockout | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/knockout/next` | admin.competition.knockout.next | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/matches/{match}/reschedule` | admin.competition.reschedule | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/competition/standings/recalculate` | admin.competition.recalc | auth, permission:matches.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/data-requests` | admin.data_requests.index | auth, permission:players.view_private, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/data-requests/{dataRequest}` | admin.data_requests.respond | auth, permission:players.view_private, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/discipline` | admin.discipline.index | auth, permission:discipline.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/discipline` | admin.discipline.store | auth, permission:discipline.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/discipline/{record}/lift` | admin.discipline.lift | auth, permission:discipline.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/integrations` | admin.integrations | auth, permission:integrations.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/integrations/drive/callback` | admin.integrations.drive.callback | auth, permission:security.manage, reauth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/integrations/drive/connect` | admin.integrations.drive.connect | auth, permission:security.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/integrations/drive/disconnect` | admin.integrations.drive.disconnect | auth, permission:security.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/integrations/jobs/{job}/retry` | admin.integrations.retry | auth, permission:integrations.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/integrations/run` | admin.integrations.run | auth, permission:integrations.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/matches/{match}/approve` | admin.matches.approve | auth, permission:results.approve, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/matches/{match}/correct` | admin.matches.correct | auth, permission:results.approve, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/matches/{match}/walkover` | admin.matches.walkover | auth, permission:results.approve, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/payments` | admin.payments.index | auth, permission:payments.verify, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/payments/{receipt}/reject` | admin.payments.reject | auth, permission:payments.verify, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/payments/{receipt}/verify` | admin.payments.verify | auth, permission:payments.verify, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/players` | admin.players.index | auth, permission:players.review, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/players/{player}` | admin.players.show | auth, permission:players.review, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/players/{player}/approve` | admin.players.approve | auth, permission:players.review, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/players/{player}/correction` | admin.players.correction | auth, permission:players.review, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/players/{player}/reinstate` | admin.discipline.reinstate | auth, permission:discipline.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/players/{player}/reject` | admin.players.reject | auth, permission:players.review, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/players/{player}/review` | admin.players.review | auth, permission:players.review, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/players/{player}/suspend` | admin.discipline.suspend | auth, permission:discipline.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/privacy` | admin.privacy.index | auth, permission:backups.manage, reauth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/privacy/players/{player}/export` | admin.privacy.export_player | auth, permission:players.view_private, reauth, role:ADMIN,SUPER_ADMIN, throttle:exports |
| POST | `/admin/privacy/players/{player}/purge` | admin.privacy.purge_player | auth, permission:backups.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/privacy/purge` | admin.privacy.purge | auth, permission:backups.manage, reauth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/refunds` | admin.refunds.index | auth, permission:payments.verify, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/refunds` | admin.refunds.store | auth, permission:payments.verify, reauth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/reports` | admin.reports.index | auth, permission:reports.export, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/reports/{report}` | admin.reports.export | auth, permission:reports.export, role:ADMIN,SUPER_ADMIN, throttle:exports |
| POST | `/admin/school-requests/{schoolRequest}` | admin.schools.requests.decide | auth, permission:schools.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/schools` | admin.schools.index | auth, permission:schools.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/schools` | admin.schools.store | auth, permission:schools.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/schools/bulk` | admin.schools.bulk | auth, permission:schools.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/schools/import` | admin.schools.import | auth, permission:schools.manage, role:ADMIN,SUPER_ADMIN |
| PUT | `/admin/schools/{school}` | admin.schools.update | auth, permission:schools.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/schools/{school}/toggle` | admin.schools.toggle | auth, permission:schools.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/settings` | admin.settings.edit | auth, permission:settings.manage, reauth, role:ADMIN,SUPER_ADMIN |
| PUT | `/admin/settings` | admin.settings.update | auth, permission:settings.manage, reauth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/squads` | admin.squads.index | auth, permission:squads.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/squads/{team}/approve` | admin.squads.approve | auth, permission:squads.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/squads/{team}/correction` | admin.squads.correction | auth, permission:squads.manage, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/squads/{team}/lock` | admin.squads.lock | auth, permission:squads.manage, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/teams` | admin.teams.index | auth, permission:teams.review, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/teams/{team}` | admin.teams.show | auth, permission:teams.review, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/teams/{team}/approve` | admin.teams.approve | auth, permission:teams.review, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/teams/{team}/correction` | admin.teams.correction | auth, permission:teams.review, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/teams/{team}/reject` | admin.teams.reject | auth, permission:teams.review, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/teams/{team}/school` | admin.teams.school | auth, permission:teams.review, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/teams/{team}/withdraw` | admin.teams.withdraw | auth, permission:teams.review, reauth, role:ADMIN,SUPER_ADMIN |
| GET | `/admin/users` | admin.users.index | auth, permission:users.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/users` | admin.users.store | auth, permission:users.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/users/{user}/reset-mfa` | admin.users.reset_mfa | auth, permission:users.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/users/{user}/revoke` | admin.users.revoke | auth, permission:users.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/users/{user}/role` | admin.users.role | auth, permission:users.manage, reauth, role:ADMIN,SUPER_ADMIN |
| POST | `/admin/users/{user}/status` | admin.users.status | auth, permission:users.manage, reauth, role:ADMIN,SUPER_ADMIN |

### captain

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/captain` | captain.dashboard | auth, role:CAPTAIN |
| GET | `/captain/attendance` | captain.attendance | auth, role:CAPTAIN |
| GET | `/captain/cards` | captain.cards.index | auth, role:CAPTAIN |
| GET | `/captain/cards/all.pdf` | captain.cards.all | auth, role:CAPTAIN, throttle:exports |
| GET | `/captain/cards/{player}.pdf` | captain.cards.pdf | auth, role:CAPTAIN, throttle:exports |
| GET | `/captain/cards/{player}.png` | captain.cards.image | auth, role:CAPTAIN |
| GET | `/captain/data-requests` | captain.data_requests.index | auth, role:CAPTAIN |
| POST | `/captain/data-requests` | captain.data_requests.store | auth, role:CAPTAIN |
| GET | `/captain/matches` | captain.matches | auth, role:CAPTAIN |
| GET | `/captain/matches/{match}/squad` | captain.matches.squad | auth, role:CAPTAIN |
| POST | `/captain/matches/{match}/squad` | captain.matches.squad.save | auth, role:CAPTAIN |
| GET | `/captain/players` | captain.players.index | auth, role:CAPTAIN |
| POST | `/captain/players` | captain.players.store | auth, role:CAPTAIN, throttle:uploads |
| POST | `/captain/players/eligibility` | captain.players.eligibility | auth, role:CAPTAIN, throttle:eligibility |
| GET | `/captain/players/new` | captain.players.create | auth, role:CAPTAIN |
| PUT | `/captain/players/{player}` | captain.players.update | auth, role:CAPTAIN, throttle:uploads |
| DELETE | `/captain/players/{player}` | captain.players.destroy | auth, role:CAPTAIN |
| GET | `/captain/players/{player}/edit` | captain.players.edit | auth, role:CAPTAIN |
| POST | `/captain/schools/request` | captain.schools.request | auth, role:CAPTAIN |
| GET | `/captain/squad` | captain.squad.show | auth, role:CAPTAIN |
| POST | `/captain/squad/submit` | captain.squad.submit | auth, role:CAPTAIN |
| POST | `/captain/team` | captain.team.store | auth, role:CAPTAIN, throttle:uploads |
| GET | `/captain/team` | captain.team.show | auth, role:CAPTAIN |
| PUT | `/captain/team` | captain.team.update | auth, role:CAPTAIN, throttle:uploads |
| GET | `/captain/team/edit` | captain.team.edit | auth, role:CAPTAIN |
| GET | `/captain/team/new` | captain.team.create | auth, role:CAPTAIN |
| POST | `/captain/team/receipts` | captain.receipts.store | auth, role:CAPTAIN, throttle:uploads |
| DELETE | `/captain/team/receipts/{receipt}` | captain.receipts.destroy | auth, role:CAPTAIN |
| POST | `/captain/team/submit` | captain.team.submit | auth, role:CAPTAIN |

### confirm-access

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/confirm-access` | reauth.show | auth |
| POST | `/confirm-access` | reauth.confirm | auth, throttle:mfa |

### documents

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/documents/{document}` | documents.show | auth |

### login

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/login` | login | guest |
| POST | `/login` |  | guest, throttle:login |

### marshal

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/marshal` | marshal.dashboard | auth, role:MARSHAL,ADMIN,SUPER_ADMIN |
| GET | `/marshal/attendance` | marshal.attendance | auth, permission:checkin.scan, role:MARSHAL,ADMIN,SUPER_ADMIN |
| POST | `/marshal/checkin/confirm` | marshal.confirm | auth, permission:checkin.scan, role:MARSHAL,ADMIN,SUPER_ADMIN, throttle:qr |
| POST | `/marshal/events/{event}/void` | marshal.match.event.void | auth, permission:results.record, role:MARSHAL,ADMIN,SUPER_ADMIN |
| GET | `/marshal/matches` | marshal.matches | auth, permission:results.record, role:MARSHAL,ADMIN,SUPER_ADMIN |
| GET | `/marshal/matches/{match}` | marshal.match | auth, permission:results.record, role:MARSHAL,ADMIN,SUPER_ADMIN |
| POST | `/marshal/matches/{match}/events` | marshal.match.event | auth, permission:results.record, role:MARSHAL,ADMIN,SUPER_ADMIN |
| POST | `/marshal/matches/{match}/result` | marshal.match.result | auth, permission:results.record, role:MARSHAL,ADMIN,SUPER_ADMIN |
| POST | `/marshal/scan` | marshal.scan | auth, permission:checkin.scan, role:MARSHAL,ADMIN,SUPER_ADMIN, throttle:qr |
| GET | `/marshal/scanner` | marshal.scanner | auth, permission:checkin.scan, role:MARSHAL,ADMIN,SUPER_ADMIN |

### mfa

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/mfa/challenge` | mfa.challenge | auth |
| POST | `/mfa/challenge` | mfa.verify | auth, throttle:mfa |
| POST | `/mfa/disable` | mfa.disable | auth |
| GET | `/mfa/setup` | mfa.setup | auth |
| POST | `/mfa/setup` | mfa.enable | auth, throttle:mfa |

### public

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/` | home | throttle:public |
| GET | `/announcements` | public.announcements | throttle:public |
| GET | `/competition/{section}` | public.competition | throttle:public |
| POST | `/email/resend` | verification.resend | auth, throttle:verification |
| GET | `/email/verify` | verification.notice | auth |
| GET | `/email/verify/{token}` | verification.verify | throttle:verification |
| GET | `/forgot-password` | password.request | guest |
| POST | `/forgot-password` | password.email | guest, throttle:password-reset |
| GET | `/info/{page}` | public.page | throttle:public |
| POST | `/locale/{locale}` | locale.set |  |
| POST | `/logout` | logout | auth |
| GET | `/portal` | portal | auth |
| POST | `/reset-password` | password.update | guest, throttle:password-reset |
| GET | `/reset-password/{token}` | password.reset | guest |
| GET | `/teams` | public.teams | throttle:public |
| POST | `/theme/{theme}` | theme.set |  |

### register

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/register` | register | guest |
| POST | `/register` |  | guest, throttle:password-reset |
