<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Assistant learns: assistant_knowledge holds the answers a reviewer wrote or approved, and the questions still
 * waiting for one; assistant_questions logs each question, the reply it got and the person's rating of that reply.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_knowledge', function (Blueprint $table) {
            $table->id();
            // candidate: a question waiting for an answer; approved: the assistant may use it; rejected: kept, never used
            $table->string('status', 12)->default('candidate');
            $table->text('question');
            $table->text('answer')->nullable();
            // admin: written by a reviewer; learned: a question people asked that the assistant could not answer well
            $table->string('source', 12)->default('admin');
            $table->unsignedInteger('uses')->default(0);
            // likes minus dislikes of the replies that used this entry
            $table->integer('helpful')->default(0);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'helpful']);
        });

        Schema::create('assistant_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('question');
            $table->text('reply');
            // ai: the local model wrote it; knowledge: an approved answer; rules: the built-in help rules
            $table->string('engine', 12);
            $table->foreignId('knowledge_id')->nullable()->constrained('assistant_knowledge')->nullOnDelete();
            // 1 helpful, -1 not helpful
            $table->tinyInteger('rating')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_questions');
        Schema::dropIfExists('assistant_knowledge');
    }
};
