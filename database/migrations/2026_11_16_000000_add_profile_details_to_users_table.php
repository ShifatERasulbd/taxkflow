<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Details asked for on the "complete your profile" step after sign-up. profile_completed_at stays
 * null until that step is saved; while it is null the app keeps sending the user back to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('country_code', 2)->nullable()->after('department_id');
            $table->string('state', 100)->nullable()->after('country_code');
            $table->string('city', 100)->nullable()->after('state');
            $table->string('company_name', 150)->nullable()->after('city');
            $table->string('company_size', 20)->nullable()->after('company_name');
            $table->timestamp('profile_completed_at')->nullable()->after('company_size');
        });

        // Accounts that existed before this step aren't sent through it.
        DB::table('users')->whereNull('profile_completed_at')->update(['profile_completed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['country_code', 'state', 'city', 'company_name', 'company_size', 'profile_completed_at']);
        });
    }
};
