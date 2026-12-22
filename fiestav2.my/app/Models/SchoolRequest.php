<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolRequest extends Model
{
    protected $fillable = ['name', 'category', 'state'];

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
