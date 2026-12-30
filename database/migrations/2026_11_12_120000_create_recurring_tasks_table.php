<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring tasks: a task made with "Repeat this task" ticked on the Task module's Create Task form.
 * The task saved from the form is the first copy; on every later repeat date a new project_tasks row
 * is added for the same person (RecurringTask::createDueTasks), linked back by recurring_task_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The local DB is re-imported from dumps now and then, so it may already have the table / column
        if (! Schema::hasTable('recurring_tasks')) {
            Schema::create('recurring_tasks', function (Blueprint $table) {
                $table->id();
                // A project's recurring task goes with the project; the department / people only drop off
                $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 150);
                $table->text('description')->nullable();
                $table->string('frequency', 10); // daily | weekly | monthly | yearly
                $table->json('weekdays')->nullable(); // weekly only: 0 (Sunday) – 6 (Saturday)
                $table->date('starts_on'); // the first copy's start date; monthly / yearly repeat on its day
                $table->date('ends_on')->nullable(); // no copies after this date; null = repeat for good
                $table->unsignedSmallInteger('duration_days')->default(0); // each copy is due this many days after it starts
                $table->date('next_date')->nullable(); // start date of the next copy; null once it has ended
                $table->string('status', 10)->default('active'); // active | paused | completed
                $table->timestamps();

                $table->index(['status', 'next_date']);
            });
        }

        if (! Schema::hasColumn('project_tasks', 'recurring_task_id')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                // Deleting a recurring task stops new copies but keeps the ones already made
                $table->foreignId('recurring_task_id')->nullable()->after('assigned_to')
                    ->constrained('recurring_tasks')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_tasks', 'recurring_task_id')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                $table->dropConstrainedForeignId('recurring_task_id');
            });
        }

        Schema::dropIfExists('recurring_tasks');
    }
};
