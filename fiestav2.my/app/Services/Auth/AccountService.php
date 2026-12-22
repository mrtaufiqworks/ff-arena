<?php

namespace App\Services\Auth;

use App\Enums\Role as RoleEnum;
use App\Exceptions\BusinessRuleException;
use App\Mail\AccountMail;
use App\Models\AuthToken;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Crypto\Fingerprinter;
use App\Services\IdentifierService;
use App\Services\Integration\IntegrationOutbox;
use App\Services\Normalizers\EmailNormalizer;
use App\Services\Normalizers\NameNormalizer;
use App\Services\Normalizers\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Account lifecycle (spec §7). Emails are located via a keyed fingerprint;
 * raw addresses are kept only in the PRIVATE_USERS vault. Messages are
 * deliberately uniform to prevent account enumeration.
 */
class AccountService
{
    public const VERIFY_EMAIL = 'VERIFY_EMAIL';
    public const RESET_PASSWORD = 'RESET_PASSWORD';

    public function __construct(
        private readonly Fingerprinter $fp,
        private readonly IdentifierService $ids,
        private readonly IntegrationOutbox $outbox,
        private readonly AuditLogger $audit,
    ) {}

    public function findByEmail(string $email): ?User
    {
        $normalized = EmailNormalizer::normalize($email);

        return User::where('email_fp', $this->fp->email(EmailNormalizer::lookupKey($normalized)))->first();
    }

    /** @return array{name:string, email:string, phone:array} */
    public function validateProfile(array $input): array
    {
        $errors = [];
        $name = NameNormalizer::normalize($input['full_name'] ?? '');
        if (! NameNormalizer::isValid($name)) {
            $errors['full_name'] = __('validation.custom.full_name.format');
        }
        $email = EmailNormalizer::normalize($input['email'] ?? '');
        if (! EmailNormalizer::isValidSyntax($email)) {
            $errors['email'] = __('validation.custom.email.format');
        } elseif (EmailNormalizer::domainStatus($email) === 'no_records') {
            $errors['email'] = __('validation.custom.email.domain');
        }
        $phone = PhoneNormalizer::parse($input['phone'] ?? '');
        if (! $phone['ok']) {
            $errors['phone'] = __('validation.phone.'.$phone['error']);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['name' => $name, 'email' => $email, 'phone' => $phone];
    }

    /** Public Captain sign-up. Returns null when the email is already registered (caller shows the same message). */
    public function registerCaptain(array $input, string $password): ?User
    {
        $p = $this->validateProfile($input);
        $existing = $this->findByEmail($p['email']);
        if ($existing) {
            $this->sendMail($p['email'], 'already_registered', ['url' => route('login')], $existing->locale);
            $this->audit->security('REGISTER_EXISTING_EMAIL', $existing->id);

            return null;
        }
        $user = $this->createUser($p, $password, RoleEnum::CAPTAIN, verified: false);
        $this->sendVerification($user, $p['email']);

        return $user;
    }

    /** Admin / Marshal accounts are created by a Super Admin only (no public registration). */
    public function createStaff(array $input, string $password, RoleEnum $role): User
    {
        if ($role === RoleEnum::CAPTAIN) {
            throw new BusinessRuleException('Captains self-register.');
        }
        $p = $this->validateProfile($input);
        if ($this->findByEmail($p['email'])) {
            throw ValidationException::withMessages(['email' => __('validation.custom.email.taken_staff')]);
        }
        $user = $this->createUser($p, $password, $role, verified: true);
        $this->audit->log('user.staff_created', 'user', $user->id, null, ['code' => $user->code, 'role' => $role->value]);

        return $user;
    }

    private function createUser(array $p, string $password, RoleEnum $role, bool $verified): User
    {
        $user = DB::transaction(function () use ($p, $password, $role, $verified) {
            $user = new User;
            $user->forceFill([
                'code' => $this->ids->next(IdentifierService::USER),
                'email_fp' => $this->fp->email(EmailNormalizer::lookupKey($p['email'])),
                'email_hint' => EmailNormalizer::hint($p['email']),
                'password' => $password,
                'status' => 'ACTIVE',
                'locale' => app()->getLocale(),
                'email_verified_at' => $verified ? now() : null,
                'password_changed_at' => now(),
            ])->save();
            $user->roles()->attach(Role::where('name', $role->value)->value('id'));
            $this->outbox->enqueue(IntegrationOutbox::VAULT_UPSERT, 'USER', $user->id, 'user-vault:'.$user->id.':v1', [
                'record_id' => $user->id,
                'fields' => ['user_code' => $user->code, 'full_name' => $p['name'], 'email' => $p['email'], 'phone' => $p['phone']['canonical'], 'role' => $role->value],
            ], 'PRIVATE_USERS');

            return $user;
        });
        $this->outbox->processEntity('USER', $user->id);

        return $user;
    }

    public function sendVerification(User $user, string $email): void
    {
        $token = $this->issueToken($user, self::VERIFY_EMAIL, 60 * 24);
        $this->sendMail($email, 'verify_email', ['url' => route('verification.verify', ['token' => $token])], $user->locale);
    }

    public function verifyEmail(string $token): bool
    {
        $row = $this->consumeToken($token, self::VERIFY_EMAIL);
        if (! $row) {
            return false;
        }
        User::where('id', $row->user_id)->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
        $this->audit->log('user.email_verified', 'user', $row->user_id);

        return true;
    }

    /** Always succeeds silently from the caller's perspective (no enumeration). */
    public function requestPasswordReset(string $email): void
    {
        $user = $this->findByEmail($email);
        if (! $user || ! $user->isActive()) {
            return;
        }
        $token = $this->issueToken($user, self::RESET_PASSWORD, 60);
        $this->sendMail(EmailNormalizer::normalize($email), 'reset_password', ['url' => route('password.reset', ['token' => $token])], $user->locale);
        $this->audit->security('PASSWORD_RESET_REQUESTED', $user->id);
    }

    public function resetPassword(string $token, string $password): bool
    {
        $row = $this->consumeToken($token, self::RESET_PASSWORD);
        if (! $row) {
            return false;
        }
        $user = User::find($row->user_id);
        $this->setPassword($user, $password);
        $this->audit->log('user.password_reset', 'user', $user->id);

        return true;
    }

    public function setPassword(User $user, string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'password_changed_at' => now(),
            'session_version' => $user->session_version + 1, // revokes all other sessions
            'remember_token' => null,
        ])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    public function revokeSessions(User $user): void
    {
        $user->forceFill(['session_version' => $user->session_version + 1, 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $this->audit->log('user.sessions_revoked', 'user', $user->id);
    }

    public function issueToken(User $user, string $purpose, int $minutes): string
    {
        AuthToken::where('user_id', $user->id)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        AuthToken::create(['user_id' => $user->id, 'purpose' => $purpose, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes($minutes)]);

        return $token;
    }

    /** Single-use, time-limited; atomic claim prevents double use under concurrency. */
    public function consumeToken(string $token, string $purpose): ?AuthToken
    {
        $row = AuthToken::where('token_hash', hash('sha256', $token))->where('purpose', $purpose)->first();
        if (! $row || $row->used_at || $row->expires_at->isPast()) {
            return null;
        }
        $claimed = AuthToken::where('id', $row->id)->whereNull('used_at')->update(['used_at' => now()]);

        return $claimed === 1 ? $row : null;
    }

    private function sendMail(string $to, string $template, array $data, ?string $locale): void
    {
        try {
            Mail::to($to)->locale($locale ?? 'en')->send(new AccountMail($template, $data));
        } catch (\Throwable $e) {
            // Delivery failure must not reveal anything to the requester; the user can request again.
            Log::error('Account email delivery failed', ['template' => $template, 'error' => class_basename($e)]);
        }
    }
}
