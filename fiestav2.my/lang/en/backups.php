<?php

return [
    'title' => 'Backups',
    'intro' => 'Encrypted backups of the database, vault rows and (optionally) private files.',
    'include_documents' => 'Include private documents',
    'create' => 'Create backup now',
    'created' => 'Backup created.',
    'deleted' => 'Backup deleted.',
    'location' => 'Stored outside the web root in :dir.',
    'restore_cli' => 'Restoration is performed from the server shell: php artisan ffarena:restore <file>.',
    'file' => 'File',
    'size' => 'Size',
    'contents' => 'Contents',
    'docs_n' => ':n document(s)',
    'verify' => 'Verify',
    'confirm_delete' => 'Delete this backup file?',
    'verified' => 'Backup verified: :tables tables, :documents documents, integrity OK.',
    'verify_failed' => 'Verification failed: :error',
];
