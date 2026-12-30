<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Assistant: the images people make (ai_images, each one's own only) and what the assistant has learned about
 * each person's taste from their ratings, downloads and "refine" requests (ai_preferences: one row per style or
 * visual quality, scored up or down). App\Services\AiAssistant\TasteLearner keeps the scores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The image this one refines ("make it brighter"), and that request
            $table->foreignId('refined_from_id')->nullable()->constrained('ai_images')->nullOnDelete();
            $table->string('instruction', 300)->nullable();
            // What the person typed, and the prompt the image was made from (enhanced or their own)
            $table->text('idea');
            $table->text('prompt');
            // Who wrote the prompt: ai (the local model), rules (the app's own), none (the person's own words)
            $table->string('enhancer', 10)->default('none');
            $table->string('style', 30)->nullable();
            $table->string('aspect', 10);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('seed');
            $table->string('model', 80);
            // pollinations (with a key) or pollinations-free
            $table->string('engine', 30);
            // The styles and visual qualities in the prompt (StyleVocabulary), which ratings teach
            $table->json('keywords')->nullable();
            // The qualities the person's learned taste added to the prompt
            $table->json('taste_applied')->nullable();
            $table->string('disk', 20);
            $table->string('path');
            $table->string('mime', 50);
            $table->unsignedInteger('size');
            // 1 liked, -1 disliked
            $table->tinyInteger('rating')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('ai_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // style (a preset such as "product") or quality (a phrase such as "soft lighting")
            $table->string('kind', 20);
            $table->string('value', 60);
            $table->integer('score')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'kind', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_preferences');
        Schema::dropIfExists('ai_images');
    }
};
