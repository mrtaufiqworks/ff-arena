<?php

namespace App\Models;

use App\Enums\Role as RoleEnum;
use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Account record. No raw personal data: name/email/phone live in PRIVATE_USERS.
 * Status, roles and MFA fields are never mass-assignable.
 */
class User extends Authenticatable
{
    use Notifiable, UsesRandomUuid;

    protected $fillable = ['locale', 'theme'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret_enc', 'mfa_recovery_codes_enc', 'email_fp'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mfa_enabled_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class, 'captain_user_id');
    }

    public function hasRole(RoleEnum|string ...$roles): bool
    {
        $names = array_map(fn ($r) => $r instanceof RoleEnum ? $r->value : $r, $roles);

        return $this->roleNames()->intersect($names)->isNotEmpty();
    }

    public function roleNames()
    {
        return $this->relationLoaded('roles') ? $this->roles->pluck('name') : $this->roles()->pluck('name');
    }

    public function primaryRole(): ?RoleEnum
    {
        foreach ([RoleEnum::SUPER_ADMIN, RoleEnum::ADMIN, RoleEnum::MARSHAL, RoleEnum::CAPTAIN] as $r) {
            if ($this->hasRole($r)) {
                return $r;
            }
        }

        return null;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->hasRole(RoleEnum::SUPER_ADMIN)) {
            return true;
        }

        return Permission::query()->where('name', $permission)
            ->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $this->roles()->pluck('roles.id')))
            ->exists();
    }

    public function requiresMfa(): bool
    {
        return $this->hasRole(RoleEnum::SUPER_ADMIN) || $this->hasRole(RoleEnum::ADMIN);
    }

    public function mfaEnabled(): bool
    {
        return $this->mfa_enabled_at !== null && $this->mfa_secret_enc !== null;
    }

    public function isActive(): bool
    {
        return $this->status === 'ACTIVE';
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    /** Raw email lives only in the PRIVATE_USERS vault; fetched at send time. */
    public function routeNotificationForMail(): ?string
    {
        return app(\App\Services\Vault\PrivateDataStore::class)->get('PRIVATE_USERS', $this->id)['email'] ?? null;
    }

    public function displayName(): string
    {
        return session('ff_display_name') && session('ff_display_name_for') === $this->id ? session('ff_display_name') : $this->code;
    }
}
