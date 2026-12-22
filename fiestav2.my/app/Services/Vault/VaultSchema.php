<?php

namespace App\Services\Vault;

/**
 * Logical worksheet layout of the Private Data Vault (spec §5.1).
 * Columns marked as encrypted are stored as AES-256-GCM ciphertext; the AAD
 * binds each cell to its sheet, record ID and column so cells cannot be swapped.
 * Row numbers are never used as identifiers — column A holds the stable record ID.
 */
final class VaultSchema
{
    public const SHEETS = [
        'PRIVATE_USERS' => [
            'columns' => ['record_id', 'user_code', 'full_name', 'email', 'phone', 'role', 'updated_at'],
            'encrypted' => ['full_name', 'email', 'phone'],
        ],
        'PRIVATE_PLAYERS' => [
            'columns' => ['record_id', 'player_code', 'team_code', 'full_name', 'mykad', 'date_of_birth', 'phone', 'email',
                'spm_candidate_no', 'spm_exam_year', 'original_school', 'updated_at'],
            'encrypted' => ['full_name', 'mykad', 'date_of_birth', 'phone', 'email', 'spm_candidate_no', 'spm_exam_year', 'original_school'],
        ],
        'PRIVATE_PAYMENTS' => [
            'columns' => ['record_id', 'receipt_code', 'team_code', 'transaction_ref', 'payer_name', 'declared_amount', 'updated_at'],
            'encrypted' => ['transaction_ref', 'payer_name'],
        ],
        'PRIVATE_DOCUMENTS' => [
            'columns' => ['record_id', 'document_kind', 'owner_code', 'vault_driver', 'provider_ref', 'original_filename', 'updated_at'],
            'encrypted' => ['provider_ref', 'original_filename'],
        ],
        'PRIVATE_REFUNDS' => [
            'columns' => ['record_id', 'team_code', 'details', 'updated_at'],
            'encrypted' => ['details'],
        ],
        'CONSENT_RECORDS' => [
            'columns' => ['record_id', 'subject_code', 'consent_type', 'policy_version', 'consented_by', 'ip_address', 'consented_at', 'updated_at'],
            'encrypted' => ['consented_by', 'ip_address'],
        ],
    ];

    public static function columns(string $sheet): array
    {
        return self::SHEETS[$sheet]['columns'] ?? throw new \InvalidArgumentException("Unknown vault sheet {$sheet}");
    }

    public static function isEncrypted(string $sheet, string $column): bool
    {
        return in_array($column, self::SHEETS[$sheet]['encrypted'], true);
    }
}
