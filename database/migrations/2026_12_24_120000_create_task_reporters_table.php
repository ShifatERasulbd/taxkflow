<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A task's reporting persons (ProjectTask::reporters); a recurring task keeps their ids for the copies it adds. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_reporters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_task_id')->constrained('project_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['project_task_id', 'user_id']);
        });

        Schema::table('recurring_tasks', function (Blueprint $table) {
            $table->json('reporter_ids')->nullable()->after('assigned_to');
        });
    }

    public function down(): void
    {
        Schema::table('recurring_tasks', fn (Blueprint $table) => $table->dropColumn('reporter_ids'));
        Schema::dropIfExists('task_reporters');
    }
};
