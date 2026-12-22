<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accreditation (cards, QR credentials, attendance), tournament operations
 * (groups, courts, matches, events, standings, discipline), communication,
 * integration outbox, audit and security events.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('player_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('PENDING');          // PENDING | ACTIVE | SUSPENDED | REVOKED | EXPIRED
            $table->unsignedInteger('current_version')->default(0);
            $table->timestamps();
        });

        Schema::create('qr_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('player_card_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->char('nonce', 32);                                  // random 128-bit, hex
            $table->char('credential_hash', 64)->unique();              // SHA-256 of opaque credential
            $table->string('status', 12)->default('ACTIVE');           // ACTIVE | REVOKED | EXPIRED
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 300)->nullable();
            $table->foreignUuid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['player_card_id', 'version']);
        });

        Schema::create('checkin_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamp('opens_at');
            $table->timestamp('closes_at');
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('attendance', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('player_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('checkin_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16);                               // CHECKED_IN | REVERSED
            $table->string('active_key', 120)->nullable()->unique();    // tournament:player while CHECKED_IN
            $table->string('method', 16);                               // QR | MANUAL | EMERGENCY
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_in_at');
            $table->string('justification', 500)->nullable();
            $table->foreignUuid('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['player_id', 'status']);
        });

        Schema::create('courts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tournament_id', 'name']);
        });

        Schema::create('tournament_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20);                                 // Group A
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->unique(['tournament_id', 'name']);
        });

        Schema::create('group_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_group_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('team_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('seed')->nullable();
            $table->timestamps();
        });

        Schema::create('matches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('code', 24)->unique();                       // FF27-M-0001
            $table->string('stage', 20);                                // GROUP | R16 | QF | SF | THIRD | FINAL
            $table->foreignId('tournament_group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('court_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('home_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignUuid('away_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(20);
            $table->string('status', 20)->default('SCHEDULED');        // SCHEDULED | LIVE | SUBMITTED | APPROVED | WALKOVER | CANCELLED
            $table->unsignedTinyInteger('home_score')->nullable();
            $table->unsignedTinyInteger('away_score')->nullable();
            $table->unsignedTinyInteger('home_penalties')->nullable();
            $table->unsignedTinyInteger('away_penalties')->nullable();
            $table->foreignUuid('walkover_winner_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->index(['tournament_id', 'scheduled_at']);
        });

        Schema::create('match_result_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('match_id')->constrained('matches')->cascadeOnDelete();
            $table->json('before')->nullable();
            $table->json('after');
            $table->string('reason', 500)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('match_squads', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignUuid('team_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('player_id')->constrained()->cascadeOnDelete();
            $table->string('kit', 4)->default('HOME');                  // HOME | AWAY
            $table->timestamps();
            $table->unique(['match_id', 'player_id']);
        });

        Schema::create('match_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignUuid('team_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                                 // GOAL | OWN_GOAL | YELLOW | RED | PENALTY_GOAL
            $table->unsignedSmallInteger('minute')->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Calculated cache: recomputed from approved match results (not source of truth).
        Schema::create('standings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_group_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(0);
            $table->unsignedTinyInteger('played')->default(0);
            $table->unsignedTinyInteger('won')->default(0);
            $table->unsignedTinyInteger('drawn')->default(0);
            $table->unsignedTinyInteger('lost')->default(0);
            $table->unsignedSmallInteger('goals_for')->default(0);
            $table->unsignedSmallInteger('goals_against')->default(0);
            $table->smallInteger('goal_difference')->default(0);
            $table->unsignedSmallInteger('points')->default(0);
            $table->timestamps();
            $table->unique(['tournament_group_id', 'team_id']);
        });

        Schema::create('disciplinary_records', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('player_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('match_id')->nullable()->constrained('matches')->nullOnDelete();
            $table->string('type', 20);                                 // YELLOW | RED | SUSPENSION | DISQUALIFICATION
            $table->unsignedTinyInteger('matches_suspended')->default(0);
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('title_en', 160);
            $table->string('title_ms', 160)->nullable();
            $table->text('body_en');
            $table->text('body_ms')->nullable();
            $table->string('audience', 20)->default('PUBLIC');         // PUBLIC | CAPTAINS | STAFF
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->uuidMorphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Transactional outbox for Google Sheets / Drive synchronisation (spec §5.5).
        Schema::create('integration_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('idempotency_key', 120)->unique();
            $table->string('type', 40);                                 // VAULT_UPSERT | DOCUMENT_UPLOAD | VAULT_DELETE | DOCUMENT_DELETE
            $table->string('target', 40)->nullable();                   // sheet name
            $table->string('entity_type', 20);
            $table->uuid('entity_id');
            $table->longText('payload_enc')->nullable();                // AES-256-GCM; deleted after success
            $table->string('status', 12)->default('PENDING');          // PENDING | PROCESSING | DONE | FAILED
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('locked_until')->nullable();
            $table->string('last_error', 500)->nullable();              // redacted
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id')->nullable()->index();
            $table->string('user_role', 40)->nullable();
            $table->string('action', 60)->index();
            $table->string('entity_type', 40)->nullable();
            $table->string('entity_id', 40)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('correlation_id', 40)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40)->index();                        // LOGIN_FAILED | MFA_FAILED | RATE_LIMITED | ...
            $table->uuid('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['security_events', 'audit_logs', 'integration_jobs', 'notifications', 'announcements',
            'disciplinary_records', 'standings', 'match_events', 'match_squads', 'match_result_history',
            'matches', 'group_teams', 'tournament_groups', 'courts', 'attendance', 'checkin_sessions',
            'qr_credentials', 'player_cards'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
