<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\Auth\AccountService;
use Illuminate\Console\Command;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Validator;

/** Secure creation of the first Super Admin from the server shell (never via the web). */
class CreateSuperAdmin extends Command
{
    protected $signature = 'ffarena:create-super-admin';

    protected $description = 'Create a Super Admin account (MFA enrolment is forced at first login)';

    public function handle(AccountService $accounts): int
    {
        $name = $this->ask('Full name');
        $email = $this->ask('Email');
        $phone = $this->ask('Malaysian mobile number');
        $password = $this->secret('Password (min 12 chars, mixed case, number, symbol)');
        $confirm = $this->secret('Confirm password');
        $v = Validator::make(['password' => $password, 'password_confirmation' => $confirm], [
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if ($v->fails()) {
            $this->error($v->errors()->first());

            return self::FAILURE;
        }
        try {
            $user = $accounts->createStaff(['full_name' => $name, 'email' => $email, 'phone' => $phone], $password, Role::SUPER_ADMIN);
            $user->roles()->syncWithoutDetaching([\App\Models\Role::where('name', 'ADMIN')->value('id')]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }
        $this->info("Super Admin {$user->code} created. Private profile sync status: ".User::find($user->id)->private_sync_status);
        $this->line('Sign in and enrol TOTP MFA immediately.');

        return self::SUCCESS;
    }
}
