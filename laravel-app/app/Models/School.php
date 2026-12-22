<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class School extends Model
{
    use UsesRandomUuid;

    protected $fillable = ['name', 'name_normalized', 'category', 'state', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'bool'];
    }

    public static function normalizeName(string $name): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $name)), 'UTF-8');
    }
}
