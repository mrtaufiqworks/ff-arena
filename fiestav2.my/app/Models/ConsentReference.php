<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class ConsentReference extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];
}
