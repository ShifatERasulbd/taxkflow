<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('return_requests', 'source')) {
                // Every existing row was synced from the 1971co store.
                $table->string('source', 30)->default('1971co')->after('remote_id')->index();
            }
        });

        // remote_id is only unique per source store (1971co and viveren each have their own
        // independent id sequence), so one store's return request mustn't overwrite the other's.
        Schema::table('return_requests', function (Blueprint $table) {
            $indexes = collect(DB::select('SHOW INDEX FROM return_requests'))->pluck('Key_name')->unique();

            if ($indexes->contains('return_requests_remote_id_unique')) {
                $table->dropUnique('return_requests_remote_id_unique');
            }

            if (! $indexes->contains('return_requests_remote_id_source_unique')) {
                $table->unique(['remote_id', 'source']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('return_requests', function (Blueprint $table) {
            $table->dropUnique(['remote_id', 'source']);
            $table->unique('remote_id');
            $table->dropColumn('source');
        });
    }
};
