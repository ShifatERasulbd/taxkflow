<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A company is now created when its owner registers (AuthController::register), before they have said
 * how big it is: its size stays empty until the profile step that follows asks for it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('size', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('organizations')->whereNull('size')->update(['size' => '1-10']);

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('size', 20)->nullable(false)->change();
        });
    }
};
