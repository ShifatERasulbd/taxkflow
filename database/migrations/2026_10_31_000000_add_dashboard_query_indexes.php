<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pending orders / per-store order counts filter on status (+ order_from)
        Schema::table('remote_orders', function (Blueprint $table) {
            $table->index(['status', 'order_from']);
        });

        // Order items are matched to products by SKU or barcode
        Schema::table('products', function (Blueprint $table) {
            $table->index('barCode');
        });

        // Sales Overview only loads recent sales
        Schema::table('retail_sales', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('remote_orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'order_from']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['barCode']);
        });

        Schema::table('retail_sales', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
