# Database Design

MySQL/MariaDB InnoDB, `utf8mb4_unicode_ci`, UUID primary keys (`char(36)`) for domain tables, timestamps in UTC. Column-level detail: `DATA_DICTIONARY.md`. Migrations: `database/migrations/2027_01_01_00000{1..6}_*.php`.

## Principles
1. **No raw personal identifiers in MySQL.** Names, MyKad, phone, email, SPM no., payer/payee details live in the Private Data Vault; MySQL rows carry a `vault_record_id`/same UUID, HMAC fingerprints (`*_fp`) and masked fragments (`mykad_last4`).
2. **Status columns are guarded** (not mass-assignable; transitions validated by enums).
3. **Nullable active keys** enforce "unique among active rows": e.g. `players.active_identity_key = tournament|mykad_fp` while active, `NULL` when released → a unique index blocks duplicates without blocking history.
4. **Money in integer cents.**
5. **Append-only history** for results (`match_result_history`) and audit (`audit_logs`).

## Entity overview
```mermaid
erDiagram
    tournaments ||--o{ tournament_settings : has
    tournaments ||--o{ registration_windows : has
    tournaments ||--o{ teams : has
    schools ||--o{ teams : represents
    users ||--o{ teams : captains
    users }o--o{ roles : user_roles
    roles }o--o{ permissions : role_permissions
    teams ||--o{ payment_receipts : pays
    teams ||--o{ refunds : refunded
    teams ||--o{ players : registers
    teams ||--o| squad_submissions : submits
    teams ||--o{ squad_amendments : amends
    players ||--o{ private_documents : owns
    players ||--o| player_cards : holds
    player_cards ||--o{ qr_credentials : versions
    checkin_sessions ||--o{ attendance : records
    players ||--o{ attendance : attends
    tournaments ||--o{ courts : uses
    tournaments ||--o{ tournament_groups : draws
    tournament_groups ||--o{ group_teams : contains
    tournament_groups ||--o{ standings : ranks
    matches ||--o{ match_events : logs
    matches ||--o{ match_squads : names
    matches ||--o{ match_result_history : corrects
    players ||--o{ disciplinary_records : sanctioned
    users ||--o{ data_requests : requests
    users ||--o{ audit_logs : acts
```

## Table groups
| Group | Tables |
|---|---|
| Identity & access | `users`, `roles`, `permissions`, `user_roles`, `role_permissions`, `auth_tokens`, `security_events`, `sessions` |
| Tournament config | `tournaments`, `tournament_settings` (JSON values, see `PolicyDefaults`), `registration_windows`, `schools`, `school_requests`, `id_sequences` (human codes `FF27-T-0001`) |
| Registration | `teams`, `payment_receipts`, `refunds`, `players`, `private_documents`, `squad_submissions`, `squad_amendments`, `consent_references` |
| Accreditation | `player_cards`, `qr_credentials` (`credential_hash` unique, `revoked_at`), `checkin_sessions`, `attendance` (`active_key` unique) |
| Competition | `courts`, `tournament_groups`, `group_teams`, `matches`, `match_squads`, `match_events` (`is_void`), `match_result_history`, `standings`, `disciplinary_records` |
| Operations | `announcements`, `notifications`, `data_requests`, `backups` |
| Integration & audit | `integration_jobs` (outbox, unique `idempotency_key`, encrypted payload), `audit_logs` |

## Key constraints
| Constraint | Purpose |
|---|---|
| `teams (tournament_id, name_normalized)` unique | no duplicate team names |
| `players.active_identity_key` unique | one active registration per MyKad per edition |
| `players.active_alumni_spm_key` unique | one active alumni per SPM no. + year |
| `players.active_home_key` / `active_away_key` unique | jersey numbers unique within team |
| `payment_receipts.active_file_key` unique | same receipt file cannot be reused |
| `qr_credentials.credential_hash` unique | QR lookup by hash only |
| `attendance.active_key` unique | one check-in per player per session |
| `integration_jobs.idempotency_key` unique | outbox exactly-once enqueue |

## Sizing
32 teams × 10 players ≈ 320 players; a few thousand rows overall plus audit logs. Shared-hosting MySQL is more than sufficient.
