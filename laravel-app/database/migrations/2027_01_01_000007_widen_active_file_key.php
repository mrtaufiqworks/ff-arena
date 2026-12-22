<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fix: payment_receipts.active_file_key holds "<tournament uuid>:<sha256 fingerprint>" = 101 chars,
 * but was created as char(100). MySQL strict mode rejected receipt uploads (SQLSTATE 22001).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_receipts', function (Blueprint $table) {
            $table->string('active_file_key', 120)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Intentionally not narrowed again: char(100) cannot hold the stored values.
    }
};
