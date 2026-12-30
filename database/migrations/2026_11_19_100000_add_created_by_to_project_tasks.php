<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who created each task: only they (or a super admin) may edit it from the Task module
 * (ProjectTask::canBeEditedBy). Existing tasks are filled in from what is known: a recurring task's
 * copies from the schedule's creator, the others from the activity log's "created" entry.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The local DB is re-imported from dumps now and then, so it may already have the column
        if (! Schema::hasColumn('project_tasks', 'created_by')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                $table->foreignId('created_by')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
            });
        }

        $hasLog = Schema::hasTable('activity_log');

        // lazyById pages by id, so filling rows in doesn't make it skip any (offset paging would)
        DB::table('project_tasks')->whereNull('created_by')->lazyById()->each(function (object $task) use ($hasLog): void {
            $creator = $task->recurring_task_id
                ? DB::table('recurring_tasks')->where('id', $task->recurring_task_id)->value('created_by')
                : null;

            // Task ids were reused after re-imports, so only an entry from around the task's own creation counts
            if (! $creator && $hasLog && $task->created_at) {
                $creator = DB::table('activity_log')
                    ->where('subject_type', 'App\\Models\\ProjectTask')
                    ->where('subject_id', $task->id)
                    ->where('event', 'created')
                    ->where('causer_type', 'App\\Models\\User')
                    ->whereBetween('created_at', [
                        Carbon::parse($task->created_at)->subMinute(),
                        Carbon::parse($task->created_at)->addMinute(),
                    ])
                    ->orderByDesc('id')
                    ->value('causer_id');
            }

            if ($creator && DB::table('users')->where('id', $creator)->exists()) {
                DB::table('project_tasks')->where('id', $task->id)->update(['created_by' => $creator]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_tasks', 'created_by')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                $table->dropConstrainedForeignId('created_by');
            });
        }
    }
};
