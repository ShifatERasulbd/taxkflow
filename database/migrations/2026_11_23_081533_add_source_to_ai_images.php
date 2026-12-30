<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a found picture came from: its licence, creator and source page, so the credit can be shown */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_images', function (Blueprint $table) {
            $table->string('license', 40)->nullable();
            $table->string('creator', 191)->nullable();
            $table->string('source_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_images', function (Blueprint $table) {
            $table->dropColumn(['license', 'creator', 'source_url']);
        });
    }
};
