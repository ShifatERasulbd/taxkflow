<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work updates: every company's people give an update at their company's Update Timing (App\Services\WorkUpdateSchedule).
 * A row is made the moment an update falls due (due_at) and filled when the person gives it (body, submitted_at),
 * so late and missing updates show as such. organization_id is the person's company at the time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_task_id')->nullable()->constrained('project_tasks')->nullOnDelete();
            $table->text('body')->nullable();
            // The Update Timing in force, in seconds
            $table->unsignedInteger('interval_seconds');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'submitted_at']);
            $table->index(['user_id', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_updates');
    }
};
