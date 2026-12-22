<?php

/*
|--------------------------------------------------------------------------
| FF ARENA configuration
|--------------------------------------------------------------------------
| Infrastructure-level settings only. Tournament policy (dates, fees,
| quotas, eligibility years, windows) lives in the `tournaments` and
| `tournament_settings` tables and is edited through the Admin Portal.
*/

return [

    'code_prefix' => env('FF_CODE_PREFIX', 'FF27'),

    'display_timezone' => env('FF_DISPLAY_TIMEZONE', 'Asia/Kuala_Lumpur'),

    /*
    | Cryptographic keys. Each key is 32 random bytes, base64-encoded and
    | prefixed with "base64:". Generate with: php artisan ffarena:generate-keys
    | Separate keys per purpose (spec §13). The "kid" lets keys rotate:
    | ciphertext records the kid that produced it.
    */
    'keys' => [
        'data' => [
            'current' => env('FF_DATA_KEY_ID', 'd1'),
            'ring' => array_filter([
                env('FF_DATA_KEY_ID', 'd1') => env('FF_DATA_KEY'),
                env('FF_DATA_KEY_PREVIOUS_ID', 'd0') => env('FF_DATA_KEY_PREVIOUS'),
            ]),
        ],
        'file' => [
            'current' => env('FF_FILE_KEY_ID', 'f1'),
            'ring' => array_filter([
                env('FF_FILE_KEY_ID', 'f1') => env('FF_FILE_KEY'),
                env('FF_FILE_KEY_PREVIOUS_ID', 'f0') => env('FF_FILE_KEY_PREVIOUS'),
            ]),
        ],
        'fp_mykad' => env('FF_FP_MYKAD_KEY'),
        'fp_email' => env('FF_FP_EMAIL_KEY'),
        'fp_spm' => env('FF_FP_SPM_KEY'),
        'fp_receipt' => env('FF_FP_RECEIPT_KEY'),
        'qr' => env('FF_QR_KEY'),
    ],

    /*
    | Private Data Vault (personal data). Drivers:
    |  - google_sheets   : Google Sheets API via service account (default, spec §5.1)
    |  - local_encrypted : encrypted JSON records outside the web root.
    |                      Must be explicitly selected by the administrator.
    */
    'data_vault' => [
        'driver' => env('FF_DATA_VAULT_DRIVER', 'google_sheets'),
        'local_path' => env('FF_DATA_VAULT_LOCAL_PATH', storage_path('app/private-vault/data')),
    ],

    /*
    | Private Document Vault (uploaded private files). Drivers:
    |  - google_drive    : Google Drive API with organiser OAuth refresh token
    |  - local_encrypted : AES-256-GCM encrypted files outside the web root
    */
    'document_vault' => [
        'driver' => env('FF_DOCUMENT_VAULT_DRIVER', 'google_drive'),
        'local_path' => env('FF_DOCUMENT_VAULT_LOCAL_PATH', storage_path('app/private-vault/documents')),
    ],

    'google' => [
        // Absolute path to the service-account JSON (keep OUTSIDE public_html).
        'service_account_json' => env('FF_GOOGLE_SERVICE_ACCOUNT_JSON'),
        // Separate spreadsheets where different access permissions are needed (spec §5.1).
        'spreadsheets' => [
            'PRIVATE_USERS' => env('FF_SHEET_USERS_ID'),
            'PRIVATE_PLAYERS' => env('FF_SHEET_PLAYERS_ID'),
            'PRIVATE_PAYMENTS' => env('FF_SHEET_PAYMENTS_ID'),
            'PRIVATE_DOCUMENTS' => env('FF_SHEET_DOCUMENTS_ID'),
            'PRIVATE_REFUNDS' => env('FF_SHEET_REFUNDS_ID'),
            'CONSENT_RECORDS' => env('FF_SHEET_CONSENT_ID'),
        ],
        'oauth_client_id' => env('FF_GOOGLE_OAUTH_CLIENT_ID'),
        'oauth_client_secret' => env('FF_GOOGLE_OAUTH_CLIENT_SECRET'),
        'drive_folder_id' => env('FF_GOOGLE_DRIVE_FOLDER_ID'),
        'http_timeout' => (int) env('FF_GOOGLE_HTTP_TIMEOUT', 20),
    ],

    'integration' => [
        'max_attempts' => (int) env('FF_SYNC_MAX_ATTEMPTS', 8),
        'base_backoff_seconds' => (int) env('FF_SYNC_BACKOFF', 30),
        'worker_time_budget_seconds' => (int) env('FF_SYNC_TIME_BUDGET', 50),
        // Attempt synchronisation immediately after the user's request commits.
        'process_inline' => (bool) env('FF_SYNC_INLINE', true),
    ],

    'uploads' => [
        'max_kb' => (int) env('FF_UPLOAD_MAX_KB', 5120),
        'staging_path' => storage_path('app/private-staging'),
        'public_logo_disk' => 'public',
    ],

    'rate_limits' => [
        'login_per_minute' => (int) env('FF_RL_LOGIN', 5),
        'password_reset_per_hour' => (int) env('FF_RL_RESET', 5),
        'eligibility_per_minute' => (int) env('FF_RL_ELIGIBILITY', 20),
        'uploads_per_minute' => (int) env('FF_RL_UPLOADS', 20),
        'qr_validate_per_minute' => (int) env('FF_RL_QR', 120),
        'exports_per_hour' => (int) env('FF_RL_EXPORTS', 30),
    ],

    'hsts' => (bool) env('FF_HSTS', false),

    'email_dns_check' => (bool) env('FF_EMAIL_DNS_CHECK', true),

    'backup_keep' => (int) env('FF_BACKUP_KEEP', 14),

    'session_idle_minutes' => (int) env('FF_SESSION_IDLE_MINUTES', 60),
    'reauth_minutes' => (int) env('FF_REAUTH_MINUTES', 15),

    /*
     * Cloudflare Turnstile bot check on login, captain registration and forgot-password.
     * Active only when BOTH keys are set. The secret key never leaves the server.
     * hostname (optional): reject tokens solved on another domain.
     */
    'turnstile' => [
        'site_key' => trim((string) env('FF_TURNSTILE_SITE_KEY', '')),
        'secret_key' => trim((string) env('FF_TURNSTILE_SECRET_KEY', '')),
        'hostname' => trim((string) env('FF_TURNSTILE_HOSTNAME', '')),
        'timeout' => (int) env('FF_TURNSTILE_TIMEOUT', 8),
    ],
];
