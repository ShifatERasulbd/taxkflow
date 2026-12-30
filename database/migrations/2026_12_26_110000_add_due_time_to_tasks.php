<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_tasks') && ! Schema::hasColumn('project_tasks', 'due_time')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                $table->time('due_time')->nullable()->after('due_date');
            });
        }

        if (Schema::hasTable('recurring_tasks') && ! Schema::hasColumn('recurring_tasks', 'due_time')) {
            Schema::table('recurring_tasks', function (Blueprint $table) {
                $table->time('due_time')->nullable()->after('duration_days');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('project_tasks') && Schema::hasColumn('project_tasks', 'due_time')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                $table->dropColumn('due_time');
            });
        }

        if (Schema::hasTable('recurring_tasks') && Schema::hasColumn('recurring_tasks', 'due_time')) {
            Schema::table('recurring_tasks', function (Blueprint $table) {
                $table->dropColumn('due_time');
            });
        }
    }
};
