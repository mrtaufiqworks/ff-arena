<?php

namespace App\Models;

use App\Enums\PlayerCategory;
use App\Enums\PlayerStatus;
use App\Models\Concerns\UsesRandomUuid;
use App\Services\Normalizers\MyKad;
use Illuminate\Database\Eloquent\Model;

class Player extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];

    protected $hidden = ['mykad_fp', 'active_identity_key', 'spm_fp', 'active_alumni_spm_key', 'active_home_key', 'active_away_key'];

    protected function casts(): array
    {
        return [
            'status' => PlayerStatus::class,
            'category' => PlayerCategory::class,
            'eligibility_snapshot' => 'array',
            'century_ambiguous' => 'bool',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'personal_data_purged_at' => 'datetime',
        ];
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    public function originalSchool()
    {
        return $this->belongsTo(School::class, 'original_school_id');
    }

    /** Typed school name (IMPORT) or the master-list school (ALUMNI). */
    public function originalSchoolLabel(): ?string
    {
        return $this->original_school_name ?: $this->originalSchool?->name;
    }

    public function photo()
    {
        return $this->belongsTo(PrivateDocument::class, 'photo_document_id');
    }

    public function certificate()
    {
        return $this->belongsTo(PrivateDocument::class, 'certificate_document_id');
    }

    public function guardianDocument()
    {
        return $this->belongsTo(PrivateDocument::class, 'guardian_document_id');
    }

    public function attendance()
    {
        return $this->hasMany(Attendance::class);
    }

    public function card()
    {
        return $this->hasOne(PlayerCard::class);
    }

    public function maskedMyKad(): string
    {
        return MyKad::maskFromLast4($this->mykad_last4);
    }
}
