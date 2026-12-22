<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5–8 additions: guardian consent documents, knockout progression,
 * disciplinary sources, refunds, data-subject requests, retention markers
 * and backup records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->foreignUuid('guardian_document_id')->nullable()->after('certificate_document_id')->constrained('private_documents')->nullOnDelete();
            $table->timestamp('personal_data_purged_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('personal_data_purged_at')->nullable();
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->unsignedTinyInteger('round')->default(1)->after('stage');
            $table->unsignedSmallInteger('bracket_position')->nullable()->after('round');
            $table->foreignUuid('winner_team_id')->nullable()->after('walkover_winner_id')->constrained('teams')->nullOnDelete();
            $table->string('notes', 500)->nullable();
        });

        Schema::table('match_events', function (Blueprint $table) {
            $table->boolean('is_void')->default(false);
        });

        Schema::table('disciplinary_records', function (Blueprint $table) {
            $table->string('source', 10)->default('MANUAL'); // AUTO | MANUAL
            $table->foreignId('match_event_id')->nullable()->constrained('match_events')->nullOnDelete();
        });

        Schema::table('tournament_groups', function (Blueprint $table) {
            $table->unsignedTinyInteger('qualifiers')->default(2);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('team_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('reason', 500);
            $table->foreignUuid('document_id')->nullable()->constrained('private_documents')->nullOnDelete();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at');
            $table->timestamps();
        });

        Schema::create('data_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tournament_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                         // ACCESS | CORRECTION | DELETION
            $table->text('details');
            $table->string('status', 20)->default('OPEN');      // OPEN | IN_PROGRESS | COMPLETED | REJECTED
            $table->text('response')->nullable();
            $table->foreignUuid('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 120)->unique();
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->json('contents');                           // which components were included
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
        Schema::dropIfExists('data_requests');
        Schema::dropIfExists('refunds');
        Schema::table('tournament_groups', fn (Blueprint $t) => $t->dropColumn('qualifiers'));
        Schema::table('disciplinary_records', function (Blueprint $t) {
            $t->dropConstrainedForeignId('match_event_id');
            $t->dropColumn('source');
        });
        Schema::table('match_events', fn (Blueprint $t) => $t->dropColumn('is_void'));
        Schema::table('matches', function (Blueprint $t) {
            $t->dropConstrainedForeignId('winner_team_id');
            $t->dropColumn(['round', 'bracket_position', 'notes']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('personal_data_purged_at'));
        Schema::table('players', function (Blueprint $t) {
            $t->dropConstrainedForeignId('guardian_document_id');
            $t->dropColumn('personal_data_purged_at');
        });
    }
};
