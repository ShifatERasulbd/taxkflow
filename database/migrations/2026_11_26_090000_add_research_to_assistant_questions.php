<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the web research did for a question (WebResearch): what was searched, how many results were checked and used,
 * each source's relevance, how sure it was and who wrote the answer. Kept so reviewers can see why an answer was given.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_questions', function (Blueprint $table) {
            $table->json('research')->nullable()->after('knowledge_id');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_questions', function (Blueprint $table) {
            $table->dropColumn('research');
        });
    }
};
