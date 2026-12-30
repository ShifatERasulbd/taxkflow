<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks on a project's Planning page. Each task sits under a department; sort_order is its
 * position inside that department's group (drag-and-drop rewrites it).
 */
return new class extends Migration
{
    public function up(): void
    {
        // The local DB is re-imported from dumps now and then, so it may already have the table
        if (Schema::hasTable('project_tasks')) {
            return;
        }

        Schema::create('project_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Required by the form; nullable only so deleting a department keeps its tasks
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('pending');
            $table->date('start_date');
            $table->date('due_date');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'department_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_tasks');
    }
};
