<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    use UsesRandomUuid;

    protected $fillable = ['title_en', 'title_ms', 'body_en', 'body_ms', 'audience'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function title(): string
    {
        return app()->getLocale() === 'ms' && $this->title_ms ? $this->title_ms : $this->title_en;
    }

    public function body(): string
    {
        return app()->getLocale() === 'ms' && $this->body_ms ? $this->body_ms : $this->body_en;
    }
}
