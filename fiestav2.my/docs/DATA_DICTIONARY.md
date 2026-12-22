# Data Dictionary

Generated from the migrated schema (`database/migrations`). Types are shown as reported by the database driver used for generation; on MySQL `uuid`→`char(36)`, `text` stays `text`, `datetime`→`datetime`. **No raw personal identifiers are stored in MySQL** — personal data lives in the Private Data Vault and is referenced by `vault_record_id`; MySQL holds only HMAC fingerprints, masked last-4 digits and operational data.

Framework tables (cache, jobs, sessions, migrations, password reset) are omitted.

## `announcements`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `title_en` | varchar | no |  |
| `title_ms` | varchar | yes |  |
| `body_en` | text | no |  |
| `body_ms` | text | yes |  |
| `audience` | varchar | no | 'PUBLIC' |
| `published_at` | datetime | yes |  |
| `created_by` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `created_by` → `users`; `tournament_id` → `tournaments`

## `attendance`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `player_id` | varchar | no |  |
| `checkin_session_id` | varchar | yes |  |
| `status` | varchar | no |  |
| `active_key` | varchar | yes |  |
| `method` | varchar | no |  |
| `verified_by` | varchar | yes |  |
| `checked_in_at` | datetime | no |  |
| `justification` | varchar | yes |  |
| `reversed_by` | varchar | yes |  |
| `reversed_at` | datetime | yes |  |
| `reversal_reason` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `active_key`

Foreign keys: `reversed_by` → `users`; `verified_by` → `users`; `checkin_session_id` → `checkin_sessions`; `player_id` → `players`; `tournament_id` → `tournaments`

## `audit_logs`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `user_id` | varchar | yes |  |
| `user_role` | varchar | yes |  |
| `action` | varchar | no |  |
| `entity_type` | varchar | yes |  |
| `entity_id` | varchar | yes |  |
| `before` | text | yes |  |
| `after` | text | yes |  |
| `reason` | varchar | yes |  |
| `correlation_id` | varchar | yes |  |
| `ip_address` | varchar | yes |  |
| `created_at` | datetime | no | CURRENT_TIMESTAMP |

## `auth_tokens`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `user_id` | varchar | no |  |
| `purpose` | varchar | no |  |
| `token_hash` | varchar | no |  |
| `expires_at` | datetime | no |  |
| `used_at` | datetime | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `token_hash`

Foreign keys: `user_id` → `users`

## `backups`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `filename` | varchar | no |  |
| `size_bytes` | integer | no |  |
| `sha256` | varchar | no |  |
| `contents` | text | no |  |
| `created_by` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `filename`

Foreign keys: `created_by` → `users`

## `checkin_sessions`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `name` | varchar | no |  |
| `opens_at` | datetime | no |  |
| `closes_at` | datetime | no |  |
| `is_active` | tinyint | no | '1' |
| `created_by` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `created_by` → `users`; `tournament_id` → `tournaments`

## `consent_references`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `subject_type` | varchar | no |  |
| `subject_id` | varchar | no |  |
| `consent_type` | varchar | no |  |
| `policy_version` | varchar | no |  |
| `recorded_by` | varchar | yes |  |
| `sync_status` | varchar | no | 'PENDING' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `recorded_by` → `users`; `tournament_id` → `tournaments`

## `courts`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `tournament_id` | varchar | no |  |
| `name` | varchar | no |  |
| `is_active` | tinyint | no | '1' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `tournament_id, name`

Foreign keys: `tournament_id` → `tournaments`

## `data_requests`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `requested_by` | varchar | no |  |
| `player_id` | varchar | yes |  |
| `type` | varchar | no |  |
| `details` | text | no |  |
| `status` | varchar | no | 'OPEN' |
| `response` | text | yes |  |
| `handled_by` | varchar | yes |  |
| `handled_at` | datetime | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `handled_by` → `users`; `player_id` → `players`; `requested_by` → `users`; `tournament_id` → `tournaments`

## `disciplinary_records`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `tournament_id` | varchar | no |  |
| `player_id` | varchar | no |  |
| `match_id` | varchar | yes |  |
| `type` | varchar | no |  |
| `matches_suspended` | integer | no | '0' |
| `notes` | varchar | yes |  |
| `is_active` | tinyint | no | '1' |
| `recorded_by` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |
| `source` | varchar | no | 'MANUAL' |
| `match_event_id` | integer | yes |  |

Foreign keys: `match_event_id` → `match_events`; `tournament_id` → `tournaments`; `player_id` → `players`; `match_id` → `matches`; `recorded_by` → `users`

## `group_teams`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `tournament_group_id` | integer | no |  |
| `team_id` | varchar | no |  |
| `seed` | integer | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `team_id`

Foreign keys: `team_id` → `teams`; `tournament_group_id` → `tournament_groups`

## `id_sequences`

| Column | Type | Null | Default |
|---|---|---|---|
| `name` | varchar | no |  |
| `last_value` | integer | no | '0' |

## `integration_jobs`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `idempotency_key` | varchar | no |  |
| `type` | varchar | no |  |
| `target` | varchar | yes |  |
| `entity_type` | varchar | no |  |
| `entity_id` | varchar | no |  |
| `payload_enc` | text | yes |  |
| `status` | varchar | no | 'PENDING' |
| `attempts` | integer | no | '0' |
| `available_at` | datetime | no |  |
| `locked_until` | datetime | yes |  |
| `last_error` | varchar | yes |  |
| `completed_at` | datetime | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `idempotency_key`

## `match_events`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `match_id` | varchar | no |  |
| `team_id` | varchar | no |  |
| `player_id` | varchar | yes |  |
| `type` | varchar | no |  |
| `minute` | integer | yes |  |
| `recorded_by` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |
| `is_void` | tinyint | no | '0' |

Foreign keys: `recorded_by` → `users`; `player_id` → `players`; `team_id` → `teams`; `match_id` → `matches`

## `match_result_history`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `match_id` | varchar | no |  |
| `before` | text | yes |  |
| `after` | text | no |  |
| `reason` | varchar | yes |  |
| `user_id` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `user_id` → `users`; `match_id` → `matches`

## `match_squads`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `match_id` | varchar | no |  |
| `team_id` | varchar | no |  |
| `player_id` | varchar | no |  |
| `kit` | varchar | no | 'HOME' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `match_id, player_id`

Foreign keys: `player_id` → `players`; `team_id` → `teams`; `match_id` → `matches`

## `matches`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `code` | varchar | no |  |
| `stage` | varchar | no |  |
| `tournament_group_id` | integer | yes |  |
| `court_id` | integer | yes |  |
| `home_team_id` | varchar | yes |  |
| `away_team_id` | varchar | yes |  |
| `scheduled_at` | datetime | yes |  |
| `duration_minutes` | integer | no | '20' |
| `status` | varchar | no | 'SCHEDULED' |
| `home_score` | integer | yes |  |
| `away_score` | integer | yes |  |
| `home_penalties` | integer | yes |  |
| `away_penalties` | integer | yes |  |
| `walkover_winner_id` | varchar | yes |  |
| `submitted_by` | varchar | yes |  |
| `approved_by` | varchar | yes |  |
| `approved_at` | datetime | yes |  |
| `is_published` | tinyint | no | '0' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |
| `round` | integer | no | '1' |
| `bracket_position` | integer | yes |  |
| `winner_team_id` | varchar | yes |  |
| `notes` | varchar | yes |  |

Unique: `code`

Foreign keys: `winner_team_id` → `teams`; `tournament_id` → `tournaments`; `tournament_group_id` → `tournament_groups`; `court_id` → `courts`; `home_team_id` → `teams`; `away_team_id` → `teams`; `walkover_winner_id` → `teams`; `submitted_by` → `users`; `approved_by` → `users`

## `notifications`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `type` | varchar | no |  |
| `notifiable_type` | varchar | no |  |
| `notifiable_id` | varchar | no |  |
| `data` | text | no |  |
| `read_at` | datetime | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

## `payment_receipts`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `team_id` | varchar | no |  |
| `code` | varchar | no |  |
| `document_id` | varchar | no |  |
| `file_fp` | varchar | no |  |
| `active_file_key` | varchar | yes |  |
| `transaction_ref_fp` | varchar | yes |  |
| `declared_amount_cents` | integer | yes |  |
| `verified_amount_cents` | integer | yes |  |
| `status` | varchar | no | 'DRAFT' |
| `uploaded_at` | datetime | no |  |
| `verified_at` | datetime | yes |  |
| `verified_by` | varchar | yes |  |
| `rejection_reason` | varchar | yes |  |
| `duplicate_ref_flag` | tinyint | no | '0' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `active_file_key`; `code`

Foreign keys: `verified_by` → `users`; `document_id` → `private_documents`; `team_id` → `teams`; `tournament_id` → `tournaments`

## `permissions`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `name` | varchar | no |  |
| `label` | varchar | no |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `name`

## `player_cards`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `player_id` | varchar | no |  |
| `status` | varchar | no | 'PENDING' |
| `current_version` | integer | no | '0' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `player_id`

Foreign keys: `player_id` → `players`

## `players`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `team_id` | varchar | no |  |
| `code` | varchar | no |  |
| `mykad_fp` | varchar | no |  |
| `active_identity_key` | varchar | yes |  |
| `mykad_last4` | varchar | no |  |
| `birth_year` | integer | no |  |
| `category` | varchar | no |  |
| `original_school_id` | varchar | yes |  |
| `spm_fp` | varchar | yes |  |
| `spm_exam_year` | integer | yes |  |
| `active_alumni_spm_key` | varchar | yes |  |
| `home_jersey` | integer | no |  |
| `away_jersey` | integer | yes |  |
| `away_effective` | integer | no |  |
| `active_home_key` | varchar | yes |  |
| `active_away_key` | varchar | yes |  |
| `photo_document_id` | varchar | yes |  |
| `certificate_document_id` | varchar | yes |  |
| `status` | varchar | no | 'PENDING_SYNC' |
| `sync_status` | varchar | no | 'PENDING' |
| `century_ambiguous` | tinyint | no | '0' |
| `eligibility_snapshot` | text | yes |  |
| `submitted_at` | datetime | yes |  |
| `approved_at` | datetime | yes |  |
| `approved_by` | varchar | yes |  |
| `correction_note` | text | yes |  |
| `rejection_reason` | text | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |
| `guardian_document_id` | varchar | yes |  |
| `personal_data_purged_at` | datetime | yes |  |

Unique: `active_alumni_spm_key`; `active_away_key`; `active_home_key`; `active_identity_key`; `code`

Foreign keys: `guardian_document_id` → `private_documents`; `tournament_id` → `tournaments`; `team_id` → `teams`; `original_school_id` → `schools`; `photo_document_id` → `private_documents`; `certificate_document_id` → `private_documents`; `approved_by` → `users`

## `private_documents`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `owner_type` | varchar | no |  |
| `owner_id` | varchar | no |  |
| `kind` | varchar | no |  |
| `vault_driver` | varchar | yes |  |
| `vault_ref` | text | yes |  |
| `staging_name` | varchar | yes |  |
| `mime` | varchar | no |  |
| `size_bytes` | integer | no |  |
| `content_fp` | varchar | no |  |
| `sync_status` | varchar | no | 'PENDING' |
| `verification_status` | varchar | no | 'PENDING' |
| `uploaded_by` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `uploaded_by` → `users`; `tournament_id` → `tournaments`

## `qr_credentials`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `player_card_id` | varchar | no |  |
| `version` | integer | no |  |
| `nonce` | varchar | no |  |
| `credential_hash` | varchar | no |  |
| `status` | varchar | no | 'ACTIVE' |
| `activated_at` | datetime | yes |  |
| `expires_at` | datetime | yes |  |
| `revoked_at` | datetime | yes |  |
| `revoked_reason` | varchar | yes |  |
| `issued_by` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `credential_hash`; `player_card_id, version`

Foreign keys: `issued_by` → `users`; `player_card_id` → `player_cards`

## `refunds`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `team_id` | varchar | no |  |
| `amount_cents` | integer | no |  |
| `reason` | varchar | no |  |
| `document_id` | varchar | yes |  |
| `recorded_by` | varchar | yes |  |
| `refunded_at` | datetime | no |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `recorded_by` → `users`; `document_id` → `private_documents`; `team_id` → `teams`; `tournament_id` → `tournaments`

## `registration_windows`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `tournament_id` | varchar | no |  |
| `window` | varchar | no |  |
| `opens_at` | datetime | no |  |
| `closes_at` | datetime | no |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `tournament_id, window`

Foreign keys: `tournament_id` → `tournaments`

## `role_permissions`

| Column | Type | Null | Default |
|---|---|---|---|
| `role_id` | integer | no |  |
| `permission_id` | integer | no |  |

Foreign keys: `permission_id` → `permissions`; `role_id` → `roles`

## `roles`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `name` | varchar | no |  |
| `label` | varchar | no |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `name`

## `school_requests`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `requested_by` | varchar | no |  |
| `name` | varchar | no |  |
| `category` | varchar | no | 'OTHER' |
| `state` | varchar | yes |  |
| `status` | varchar | no | 'PENDING' |
| `school_id` | varchar | yes |  |
| `reviewed_by` | varchar | yes |  |
| `reviewed_at` | datetime | yes |  |
| `review_note` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `reviewed_by` → `users`; `school_id` → `schools`; `requested_by` → `users`

## `schools`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `name` | varchar | no |  |
| `name_normalized` | varchar | no |  |
| `category` | varchar | no | 'OTHER' |
| `state` | varchar | yes |  |
| `is_active` | tinyint | no | '1' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `name_normalized`

## `security_events`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `type` | varchar | no |  |
| `user_id` | varchar | yes |  |
| `ip_address` | varchar | yes |  |
| `context` | text | yes |  |
| `created_at` | datetime | no | CURRENT_TIMESTAMP |

## `squad_amendments`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `team_id` | varchar | no |  |
| `player_id` | varchar | yes |  |
| `action` | varchar | no |  |
| `before` | text | yes |  |
| `after` | text | yes |  |
| `user_id` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Foreign keys: `user_id` → `users`; `player_id` → `players`; `team_id` → `teams`

## `squad_submissions`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `team_id` | varchar | no |  |
| `status` | varchar | no | 'NOT_STARTED' |
| `submitted_at` | datetime | yes |  |
| `regulations_accepted_at` | datetime | yes |  |
| `approved_at` | datetime | yes |  |
| `approved_by` | varchar | yes |  |
| `locked_at` | datetime | yes |  |
| `locked_by` | varchar | yes |  |
| `correction_note` | text | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `team_id`

Foreign keys: `locked_by` → `users`; `approved_by` → `users`; `team_id` → `teams`

## `standings`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `tournament_group_id` | integer | no |  |
| `team_id` | varchar | no |  |
| `position` | integer | no | '0' |
| `played` | integer | no | '0' |
| `won` | integer | no | '0' |
| `drawn` | integer | no | '0' |
| `lost` | integer | no | '0' |
| `goals_for` | integer | no | '0' |
| `goals_against` | integer | no | '0' |
| `goal_difference` | integer | no | '0' |
| `points` | integer | no | '0' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `tournament_group_id, team_id`

Foreign keys: `team_id` → `teams`; `tournament_group_id` → `tournament_groups`

## `teams`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `tournament_id` | varchar | no |  |
| `code` | varchar | no |  |
| `captain_user_id` | varchar | no |  |
| `name` | varchar | no |  |
| `name_normalized` | varchar | no |  |
| `school_id` | varchar | yes |  |
| `logo_path` | varchar | yes |  |
| `status` | varchar | no | 'DRAFT' |
| `payment_status` | varchar | no | 'UNPAID' |
| `verified_amount_cents` | integer | no | '0' |
| `waitlist_position` | integer | yes |  |
| `submitted_at` | datetime | yes |  |
| `approved_at` | datetime | yes |  |
| `approved_by` | varchar | yes |  |
| `correction_note` | text | yes |  |
| `rejection_reason` | text | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `code`; `tournament_id, captain_user_id`; `tournament_id, name_normalized`

Foreign keys: `approved_by` → `users`; `school_id` → `schools`; `captain_user_id` → `users`; `tournament_id` → `tournaments`

## `tournament_groups`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `tournament_id` | varchar | no |  |
| `name` | varchar | no |  |
| `sort_order` | integer | no | '0' |
| `is_published` | tinyint | no | '0' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |
| `qualifiers` | integer | no | '2' |

Unique: `tournament_id, name`

Foreign keys: `tournament_id` → `tournaments`

## `tournament_settings`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | integer | no |  |
| `tournament_id` | varchar | no |  |
| `key` | varchar | no |  |
| `value` | text | no |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `tournament_id, key`

Foreign keys: `tournament_id` → `tournaments`

## `tournaments`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `edition` | integer | no |  |
| `name` | varchar | no |  |
| `code_prefix` | varchar | no |  |
| `venue` | varchar | no |  |
| `tournament_date` | date | no |  |
| `start_time` | time | no |  |
| `end_time` | time | no |  |
| `timezone` | varchar | no | 'Asia/Kuala_Lumpur' |
| `currency` | varchar | no | 'MYR' |
| `fee_cents` | integer | no |  |
| `min_players` | integer | no |  |
| `max_players` | integer | no |  |
| `max_imports` | integer | no |  |
| `min_matchday_attendance` | integer | no | '5' |
| `alumni_birth_year` | integer | no |  |
| `earliest_import_birth_year` | integer | no |  |
| `max_teams` | integer | yes |  |
| `waitlist_enabled` | tinyint | no | '1' |
| `allow_multiple_teams_per_school` | tinyint | no | '0' |
| `team_name_max_length` | integer | no | '40' |
| `player_email_verification` | tinyint | no | '0' |
| `is_active` | tinyint | no | '0' |
| `status` | varchar | no | 'SETUP' |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |

Unique: `edition`

## `user_roles`

| Column | Type | Null | Default |
|---|---|---|---|
| `user_id` | varchar | no |  |
| `role_id` | integer | no |  |

Foreign keys: `role_id` → `roles`; `user_id` → `users`

## `users`

| Column | Type | Null | Default |
|---|---|---|---|
| `id` | varchar | no |  |
| `code` | varchar | no |  |
| `email_fp` | varchar | no |  |
| `email_hint` | varchar | no |  |
| `password` | varchar | no |  |
| `status` | varchar | no | 'ACTIVE' |
| `locale` | varchar | no | 'en' |
| `theme` | varchar | no | 'system' |
| `email_verified_at` | datetime | yes |  |
| `mfa_secret_enc` | text | yes |  |
| `mfa_enabled_at` | datetime | yes |  |
| `mfa_recovery_codes_enc` | text | yes |  |
| `mfa_last_used_step` | integer | yes |  |
| `password_changed_at` | datetime | yes |  |
| `last_login_at` | datetime | yes |  |
| `session_version` | integer | no | '1' |
| `private_sync_status` | varchar | no | 'PENDING' |
| `remember_token` | varchar | yes |  |
| `created_at` | datetime | yes |  |
| `updated_at` | datetime | yes |  |
| `personal_data_purged_at` | datetime | yes |  |

Unique: `code`; `email_fp`

