<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds updateInterval to the update_timings table, which 2026_11_21_082317_create_update_timings_table
 * already created (with only id + timestamps) before this column was planned.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('update_timings', function (Blueprint $table) {
            $table->string('updateInterval')->after('id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('update_timings', function (Blueprint $table) {
            $table->dropColumn('updateInterval');
        });
    }
};
