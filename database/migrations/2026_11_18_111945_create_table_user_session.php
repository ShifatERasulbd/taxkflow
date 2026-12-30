<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('table_user_session', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('work_date')->index();
            // dateTime, not timestamp: with MariaDB's explicit_defaults_for_timestamp off (the XAMPP default),
            // a NOT NULL timestamp gets an implicit default: the first one CURRENT_TIMESTAMP ON UPDATE
            // CURRENT_TIMESTAMP (logged_in_at would reset on every update), the next one '0000-00-00', which
            // strict mode rejects ("Invalid default value for 'last_seen_at'")
            $table->dateTime('logged_in_at');
            $table->dateTime('last_seen_at');
            $table->dateTime('logged_out_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('table_user_session');
    }
};
