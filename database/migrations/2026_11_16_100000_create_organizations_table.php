<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The customer's own company: created when a self-registered user finishes the profile step, which
 * makes them its owner, and joined by the users that owner adds on My Team. Not the `companies`
 * table, which holds the client companies that projects are for.
 *
 * Replaces users.company_name / company_size from the previous migration, so the name lives once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('size', 20);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('department_id')
                ->constrained('organizations')->nullOnDelete();
        });

        DB::table('users')->whereNotNull('company_name')->orderBy('id')->each(function (object $user): void {
            $organizationId = DB::table('organizations')->insertGetId([
                'name' => $user->company_name,
                'size' => $user->company_size ?? '1-10',
                'owner_id' => $user->id,
                'created_at' => $user->profile_completed_at ?? now(),
                'updated_at' => now(),
            ]);

            DB::table('users')->where('id', $user->id)->update(['organization_id' => $organizationId]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['company_name', 'company_size']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('company_name', 150)->nullable()->after('city');
            $table->string('company_size', 20)->nullable()->after('company_name');
        });

        DB::table('organizations')->orderBy('id')->each(function (object $organization): void {
            DB::table('users')->where('organization_id', $organization->id)
                ->update(['company_name' => $organization->name, 'company_size' => $organization->size]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });

        Schema::dropIfExists('organizations');
    }
};
