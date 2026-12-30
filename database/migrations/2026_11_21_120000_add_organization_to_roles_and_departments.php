<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles and departments belong to a company (organization_id); null = shared, managed by the super admin.
 * A company role may also be tagged with one of the company's departments.
 * Names are unique per company instead of app-wide, so every company can have its own "Sales" or "Manager"
 * (shared ones, whose organization_id is null, are kept unique by the validation rules).
 * Deleting a company leaves its roles and departments as shared ones, so nobody silently loses access.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->dropUnique('departments_name_unique');
            $table->unique(['organization_id', 'name']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('slug')->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
            $table->dropUnique('roles_slug_unique');
            $table->unique(['organization_id', 'slug']);
        });

        // User::isSuperAdmin() goes by the slug: only the app's own (company-less) role may ever carry it
        DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_super_admin_is_shared CHECK (slug <> 'super-admin' OR organization_id IS NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE roles DROP CONSTRAINT roles_super_admin_is_shared');

        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'slug']);
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('organization_id');
            $table->unique('slug');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'name']);
            $table->dropConstrainedForeignId('organization_id');
            $table->unique('name');
        });
    }
};
