<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users, RBAC, authentication tokens and human-readable ID sequences.
 * Personal data (name, email, phone) is NOT stored here: it lives in the
 * PRIVATE_USERS vault sheet. MySQL holds only a keyed email fingerprint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('id_sequences', function (Blueprint $table) {
            $table->string('name', 40)->primary(); // e.g. FF27-T
            $table->unsignedInteger('last_value')->default(0);
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 24)->unique();                 // FF27-U-0001 (display only)
            $table->char('email_fp', 64)->unique();               // HMAC-SHA256(normalised email)
            $table->string('email_hint', 64);                     // masked, e.g. a***@g***.com
            $table->string('password');
            $table->string('status', 20)->default('ACTIVE');      // ACTIVE | SUSPENDED
            $table->string('locale', 5)->default('en');
            $table->string('theme', 10)->default('system');
            $table->timestamp('email_verified_at')->nullable();
            $table->text('mfa_secret_enc')->nullable();           // AES-256-GCM
            $table->timestamp('mfa_enabled_at')->nullable();
            $table->text('mfa_recovery_codes_enc')->nullable();   // AES-256-GCM JSON of hashes
            $table->unsignedBigInteger('mfa_last_used_step')->nullable(); // TOTP replay guard
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->unsignedInteger('session_version')->default(1); // bump => revoke sessions
            $table->string('private_sync_status', 12)->default('PENDING'); // PENDING|SYNCED|FAILED
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();      // SUPER_ADMIN, ADMIN, MARSHAL, CAPTAIN
            $table->string('label', 80);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('label', 120);
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('auth_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);              // VERIFY_EMAIL | RESET_PASSWORD
            $table->char('token_hash', 64)->unique();   // SHA-256 of 256-bit random token
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_tokens');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
        Schema::dropIfExists('id_sequences');
    }
};
