<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks made from the Task module may stand alone (a department + an assignee, no project).
 * Those show on the assignee's My Tasks page only; project tasks also show on the project's Planning page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Stand-alone tasks have nowhere to go once a project is required again
        DB::table('project_tasks')->whereNull('project_id')->delete();

        Schema::table('project_tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable(false)->change();
        });
    }
};
