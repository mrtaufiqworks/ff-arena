# Matchday Contingency Plan

## Before the day (T-7 to T-1)
- [ ] Squads locked; Player Cards generated; captains told to download/print cards (Captain → Player Cards → PDF).
- [ ] Admin → Check-in: create the matchday check-in session(s) with correct open/close times.
- [ ] Admin → Check-in → **Emergency list PDF**: print 2 copies per check-in desk (photo, name, team, code, jersey; sensitive identifiers masked). Store in sealed envelopes; destroy after the event.
- [ ] Admin → Reports: print fixtures, team sheets, standings templates.
- [ ] Full backup created and downloaded (Admin → Backups).
- [ ] Each marshal logs in on their phone, opens Scanner, grants camera, scans a test card. Add to home screen (PWA).
- [ ] Mobile data plan / pocket Wi-Fi for desks; power banks; at least one laptop with the admin portal.
- [ ] Marshal accounts created; passwords delivered privately; roles checked.

## On the day — normal flow
1. Marshal opens Scanner → scans QR → compares photo with the person → **Confirm**.
2. Red screen = do not admit; read the reason (suspended, revoked, expired, not approved, squad not locked, already checked in at HH:MM).
3. Captain names the match squad per match (Captain → Matches) before kick-off.
4. Marshal records goals/cards on Marshal → Matches → match page and submits the result; admin approves.

## Failure scenarios
| Problem | Response |
|---|---|
| QR won't scan (glare, cracked screen) | Increase phone brightness; try printed card; else Marshal → Scanner → "manual entry" (paste/type the `FFQ1-…` credential if the captain can copy it) **or** Admin → Check-in → Manual check-in by player with justification ("QR unreadable") |
| Player lost phone/card | Verify identity against the emergency list photo; manual check-in with justification; admin can regenerate QR (old one is revoked immediately) |
| Camera blocked in browser | Browser settings → allow camera for the site; HTTPS is required; use another device |
| Venue internet down | Use emergency list PDF; record check-ins on paper (time, player code, marshal); enter them later as manual check-ins with justification "offline at HH:MM". Keep match scores on paper match sheets |
| Website down / hosting outage | Continue on paper; admin enters results afterwards; publish standings once restored |
| Google Sheets/Drive unreachable | Check-in still works (cards and attendance are in MySQL; names may show "unavailable") — rely on photo from printed card/emergency list; Integration Health will retry automatically |
| Suspicious duplicate (two people with same card) | Second scan shows "already checked in at HH:MM" — escalate to tournament director; compare photo; audit log shows who scanned |
| Disputed result | Admin approves only after referee sheet check; later corrections require a reason and are kept in history |
| Team no-show | Admin → Matches → Walkover (⚙ 3–0) with reason |
| Red card / accumulation | Recorded on match page; suspension applies automatically to the next match; scanner and squad selection will block the player |
| Wrong player checked in | Admin → Check-in → reverse with justification |

## After the day
- Approve all results; publish final standings.
- Cards/QR expire automatically ⚙ 24 h after the event end.
- Collect and shred printed emergency lists and paper check-in sheets after entering data.
- Remove or suspend marshal accounts.
- Full backup and download.
- Diarise the retention purge (⚙ 180 days after the event).
