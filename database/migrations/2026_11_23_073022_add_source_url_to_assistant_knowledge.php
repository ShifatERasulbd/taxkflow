<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Collected items remember the link they came from, so the collector updates an item instead of adding it twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_knowledge', function (Blueprint $table) {
            $table->string('source_url', 255)->nullable()->index()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_knowledge', function (Blueprint $table) {
            $table->dropIndex(['source_url']);
            $table->dropColumn('source_url');
        });
    }
};
