<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The browser's timezone decides which day (work_date) a session counts toward and where
     * midnight falls when a session runs past it, also when it is closed by logout (no browser data).
     */
    public function up(): void
    {
        Schema::table('table_user_session', function (Blueprint $table) {
            $table->string('timezone', 64)->nullable()->after('duration_seconds');
            $table->index(['user_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::table('table_user_session', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'work_date']);
            $table->dropColumn('timezone');
        });
    }
};
