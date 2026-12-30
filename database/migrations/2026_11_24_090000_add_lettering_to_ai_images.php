<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The words set on a picture by the app (App\Services\AiAssistant\Lettering: text, font, colours, layout), since the
 * image engine cannot write. Kept so the words are added once the engine has drawn the picture, and so a change
 * ("white on black", "change the name to …") can set them again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_images', function (Blueprint $table) {
            $table->json('lettering')->nullable()->after('prompt');
        });
    }

    public function down(): void
    {
        Schema::table('ai_images', function (Blueprint $table) {
            $table->dropColumn('lettering');
        });
    }
};
