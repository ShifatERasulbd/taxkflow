<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sub-tasks: a task split into smaller ones ("Split into sub-tasks") keeps them as ordinary tasks
 * with `parent_id` pointing at it, so each shows on its assignee's My Tasks, the boards, the Gantt
 * and the calendar like any other task. One level only (a sub-task isn't split again).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('project_tasks', 'parent_id')) {
            return;
        }

        Schema::table('project_tasks', function (Blueprint $table) {
            // ProjectTask deletes a task's sub-tasks with it; nullOnDelete only covers rows removed by hand
            $table->foreignId('parent_id')->nullable()->after('recurring_task_id')
                ->constrained('project_tasks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('project_tasks', 'parent_id')) {
            return;
        }

        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
