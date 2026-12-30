<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures drawn by the local image engine take minutes on a CPU, so a picture is kept as soon as it is asked for:
 * pending (job_id: the engine's job) until it is drawn (ready) or could not be (failed, with the reason in error).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_images', function (Blueprint $table) {
            $table->string('status', 12)->default('ready')->after('user_id');
            $table->string('job_id', 64)->nullable()->after('status');
            $table->string('error', 300)->nullable()->after('job_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_images', function (Blueprint $table) {
            $table->dropColumn(['status', 'job_id', 'error']);
        });
    }
};
