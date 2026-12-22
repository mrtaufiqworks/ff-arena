<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tournament editions, configurable policy, registration windows and schools.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedSmallInteger('edition')->unique();     // 2027
            $table->string('name', 120);                            // FUTSAL FIESTA 2027
            $table->string('code_prefix', 8);                       // FF27
            $table->string('venue', 160);
            $table->date('tournament_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('timezone', 40)->default('Asia/Kuala_Lumpur');
            $table->string('currency', 3)->default('MYR');
            $table->unsignedInteger('fee_cents');                   // integer cents, never float
            $table->unsignedTinyInteger('min_players');
            $table->unsignedTinyInteger('max_players');
            $table->unsignedTinyInteger('max_imports');
            $table->unsignedTinyInteger('min_matchday_attendance')->default(5);
            $table->unsignedSmallInteger('alumni_birth_year');
            $table->unsignedSmallInteger('earliest_import_birth_year');
            $table->unsignedSmallInteger('max_teams')->nullable();  // null = unlimited
            $table->boolean('waitlist_enabled')->default(true);
            $table->boolean('allow_multiple_teams_per_school')->default(false);
            $table->unsignedTinyInteger('team_name_max_length')->default(40);
            $table->boolean('player_email_verification')->default(false);
            $table->boolean('is_active')->default(false);
            $table->string('status', 20)->default('SETUP');        // SETUP | OPEN | LIVE | CLOSED | ARCHIVED
            $table->timestamps();
        });

        // Policies pending organiser decision (spec §8.3) and other extensible settings.
        Schema::create('tournament_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('key', 80);
            $table->text('value');                                  // JSON-encoded
            $table->timestamps();
            $table->unique(['tournament_id', 'key']);
        });

        Schema::create('registration_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('window', 20);                           // TEAM | PLAYER | AMENDMENT | FINAL
            $table->timestamp('opens_at');                          // stored UTC
            $table->timestamp('closes_at');                         // stored UTC
            $table->timestamps();
            $table->unique(['tournament_id', 'window']);
        });

        Schema::create('schools', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('name_normalized', 160)->unique();
            $table->string('category', 20)->default('OTHER');      // SBP | MRSM | SMK | OTHER
            $table->string('state', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('school_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('category', 20)->default('OTHER');
            $table->string('state', 40)->nullable();
            $table->string('status', 20)->default('PENDING');      // PENDING | APPROVED | REJECTED
            $table->foreignUuid('school_id')->nullable()->constrained('schools')->nullOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_requests');
        Schema::dropIfExists('schools');
        Schema::dropIfExists('registration_windows');
        Schema::dropIfExists('tournament_settings');
        Schema::dropIfExists('tournaments');
    }
};
