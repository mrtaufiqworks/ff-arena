<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\PlayerStatus;
use App\Enums\TeamStatus;
use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Team extends Model
{
    use UsesRandomUuid;

    /** Only presentation fields are fillable; status/payment/approval are set by services. */
    protected $fillable = ['name', 'school_id'];

    protected function casts(): array
    {
        return [
            'status' => TeamStatus::class,
            'payment_status' => PaymentStatus::class,
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captain_user_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PaymentReceipt::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    public function activePlayers(): HasMany
    {
        return $this->hasMany(Player::class)->whereIn('status', PlayerStatus::activeValues());
    }

    public function squad(): HasOne
    {
        return $this->hasOne(SquadSubmission::class);
    }

    public function isApprovedAndPaid(): bool
    {
        return $this->status === TeamStatus::APPROVED && in_array($this->payment_status, [PaymentStatus::VERIFIED, PaymentStatus::OVERPAID], true);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset('uploads/'.$this->logo_path) : null;
    }
}
