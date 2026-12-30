<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Physical size per product variant (color_id + size_id): dimensions in inches, weight in pounds.
        // Some databases already have these columns from an earlier schema, so only add the missing ones.
        $missingColumns = array_values(array_filter(
            ['length', 'width', 'height', 'weight'],
            fn (string $column) => ! Schema::hasColumn('products', $column)
        ));

        if ($missingColumns === []) {
            return;
        }

        Schema::table('products', function (Blueprint $table) use ($missingColumns) {
            foreach ($missingColumns as $column) {
                $table->decimal($column, 10, 2)->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentionally left in place: the columns can predate this migration and hold existing variant data.
    }
};
