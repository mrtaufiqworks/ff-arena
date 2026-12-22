<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class PrivateDocument extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];

    protected $hidden = ['vault_ref', 'staging_name', 'content_fp'];
}
