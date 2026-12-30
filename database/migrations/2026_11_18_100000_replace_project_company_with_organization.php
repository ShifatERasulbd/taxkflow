<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A project belongs to an organization (a customer's own company) instead of a client company: the
 * `companies` table and its pages are no longer used. projects.company_id goes; projects made before
 * this have no organization until someone picks one on the Edit Project page.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The companies table may already be gone while this key still points at it
        $hasCompanyKey = collect(Schema::getForeignKeys('projects'))->contains(fn (array $key) => $key['columns'] === ['company_id']);

        Schema::table('projects', function (Blueprint $table) use ($hasCompanyKey) {
            if ($hasCompanyKey) {
                $table->dropForeign(['company_id']);
            }
            $table->dropColumn('company_id');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('status')->constrained('organizations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });

        // The old company links can't be brought back; the column returns empty and without its key
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->nullable()->after('status');
        });
    }
};
