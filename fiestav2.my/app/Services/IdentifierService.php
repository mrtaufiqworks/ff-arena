<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Human-readable identifiers such as FF27-T-0001 (spec §5.4).
 * Display only — never used for authentication or as foreign keys.
 */
class IdentifierService
{
    public const TEAM = 'T';
    public const PLAYER = 'P';
    public const USER = 'U';
    public const MATCH = 'M';
    public const RECEIPT = 'R';

    public function next(string $kind, ?string $prefix = null): string
    {
        $prefix ??= config('ffarena.code_prefix');
        $name = "{$prefix}-{$kind}";

        return DB::transaction(function () use ($name) {
            $row = DB::table('id_sequences')->where('name', $name)->lockForUpdate()->first();
            if (! $row) {
                DB::table('id_sequences')->insertOrIgnore(['name' => $name, 'last_value' => 0]);
                $row = DB::table('id_sequences')->where('name', $name)->lockForUpdate()->first();
            }
            $value = $row->last_value + 1;
            DB::table('id_sequences')->where('name', $name)->update(['last_value' => $value]);

            return sprintf('%s-%04d', $name, $value);
        });
    }
}
