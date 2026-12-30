<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Some databases already have these columns from an earlier schema, so only add the missing ones.
        Schema::table('remote_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('remote_orders', 'subtotal')) {
                $table->decimal('subtotal', 10, 2)->nullable()->after('total');
            }

            foreach (['shipping_amazon' => 'subtotal', 'shipping_actual' => 'shipping_amazon', 'tax' => 'shipping_actual', 'amazon_fee' => 'tax'] as $column => $after) {
                if (! Schema::hasColumn('remote_orders', $column)) {
                    $table->decimal($column, 10, 2)->default(0)->after($after);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('remote_orders', function (Blueprint $table) {
            $table->dropColumn(['subtotal', 'shipping_amazon', 'shipping_actual', 'tax', 'amazon_fee']);
        });
    }
};
