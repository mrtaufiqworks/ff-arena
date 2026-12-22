<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teams, payments, players, private document references and squads.
 *
 * Uniqueness that must only apply to ACTIVE records uses the "nullable active
 * key" pattern: the column holds a composite key while the record is active and
 * NULL otherwise. Unique indexes ignore NULLs in MySQL, MariaDB and SQLite, so
 * the database itself rejects concurrent duplicates without functional indexes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->restrictOnDelete();
            $table->string('code', 24)->unique();                       // FF27-T-0001
            $table->foreignUuid('captain_user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('name_normalized', 80);
            $table->foreignUuid('school_id')->nullable()->constrained('schools')->restrictOnDelete();
            $table->string('logo_path', 160)->nullable();               // public asset (intentionally public)
            $table->string('status', 24)->default('DRAFT');
            $table->string('payment_status', 24)->default('UNPAID');
            $table->unsignedInteger('verified_amount_cents')->default(0); // cached sum of VERIFIED receipts
            $table->unsignedInteger('waitlist_position')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('correction_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->unique(['tournament_id', 'name_normalized']);
            $table->unique(['tournament_id', 'captain_user_id']);       // one team per captain per edition
            $table->index(['tournament_id', 'status']);
        });

        // Metadata for files held in the Private Document Vault (Google Drive or encrypted local).
        Schema::create('private_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->restrictOnDelete();
            $table->string('owner_type', 20);                           // TEAM | PLAYER | USER
            $table->uuid('owner_id');
            $table->string('kind', 24);                                 // RECEIPT | SPM_CERT | PHOTO | SUPPORTING | REFUND
            $table->string('vault_driver', 20)->nullable();
            $table->text('vault_ref')->nullable();                      // encrypted provider reference
            $table->string('staging_name', 80)->nullable();             // encrypted temp file awaiting upload
            $table->string('mime', 60);
            $table->unsignedInteger('size_bytes');
            $table->char('content_fp', 64);                             // HMAC of file bytes (duplicate detection)
            $table->string('sync_status', 12)->default('PENDING');     // PENDING | SYNCED | FAILED
            $table->string('verification_status', 20)->default('PENDING'); // PENDING | VERIFIED | REJECTED | SUPERSEDED
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['owner_type', 'owner_id', 'kind']);
        });

        Schema::create('payment_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('team_id')->constrained()->cascadeOnDelete();
            $table->string('code', 24)->unique();                       // FF27-R-0001
            $table->foreignUuid('document_id')->constrained('private_documents')->restrictOnDelete();
            $table->char('file_fp', 64);
            $table->string('active_file_key', 120)->nullable()->unique(); // tournament:file_fp while not REMOVED/REJECTED
            $table->char('transaction_ref_fp', 64)->nullable()->index(); // raw reference in PRIVATE_PAYMENTS
            $table->unsignedInteger('declared_amount_cents')->nullable();
            $table->unsignedInteger('verified_amount_cents')->nullable();
            $table->string('status', 24)->default('DRAFT');            // DRAFT | PENDING_VERIFICATION | VERIFIED | REJECTED
            $table->timestamp('uploaded_at');
            $table->timestamp('verified_at')->nullable();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejection_reason', 500)->nullable();
            $table->boolean('duplicate_ref_flag')->default(false);
            $table->timestamps();
        });

        Schema::create('players', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('team_id')->constrained()->restrictOnDelete();
            $table->string('code', 24)->unique();                       // FF27-P-0001
            $table->char('mykad_fp', 64)->index();                      // HMAC-SHA256(normalised MyKad)
            $table->string('active_identity_key', 120)->nullable()->unique(); // tournament:mykad_fp while active
            $table->char('mykad_last4', 4);                             // for masked display ******-**-1234
            $table->unsignedSmallInteger('birth_year');
            $table->string('category', 10);                             // ALUMNI | IMPORT
            $table->foreignUuid('original_school_id')->nullable()->constrained('schools')->restrictOnDelete();
            $table->char('spm_fp', 64)->nullable()->index();
            $table->unsignedSmallInteger('spm_exam_year')->nullable();
            $table->string('active_alumni_spm_key', 120)->nullable()->unique(); // tournament:spm_fp for active ALUMNI
            $table->unsignedTinyInteger('home_jersey');
            $table->unsignedTinyInteger('away_jersey')->nullable();
            $table->unsignedTinyInteger('away_effective');              // away ?? home
            $table->string('active_home_key', 60)->nullable()->unique(); // team:home while active
            $table->string('active_away_key', 60)->nullable()->unique(); // team:away_effective while active
            $table->foreignUuid('photo_document_id')->nullable()->constrained('private_documents')->nullOnDelete();
            $table->foreignUuid('certificate_document_id')->nullable()->constrained('private_documents')->nullOnDelete();
            $table->string('status', 24)->default('PENDING_SYNC');
            $table->string('sync_status', 12)->default('PENDING');     // PENDING | SYNCED | FAILED
            $table->boolean('century_ambiguous')->default(false);
            $table->json('eligibility_snapshot')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('correction_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['team_id', 'status']);
        });

        Schema::create('squad_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('team_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('NOT_STARTED');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('regulations_accepted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->foreignUuid('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('correction_note')->nullable();
            $table->timestamps();
        });

        Schema::create('squad_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('team_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);                               // ADD | UPDATE | REMOVE | REPLACE_DOCUMENT | JERSEY_CHANGE
            $table->json('before')->nullable();                         // non-sensitive fields only
            $table->json('after')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('consent_references', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->restrictOnDelete();
            $table->string('subject_type', 20);                          // USER | PLAYER
            $table->uuid('subject_id');
            $table->string('consent_type', 40);                          // PDPA_REGISTRATION | REGULATIONS | GUARDIAN
            $table->string('policy_version', 20);
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sync_status', 12)->default('PENDING');
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_references');
        Schema::dropIfExists('squad_amendments');
        Schema::dropIfExists('squad_submissions');
        Schema::dropIfExists('players');
        Schema::dropIfExists('payment_receipts');
        Schema::dropIfExists('private_documents');
        Schema::dropIfExists('teams');
    }
};
