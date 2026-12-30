<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remote_orders', function (Blueprint $table) {
            // Carrier tracking status of the Veeqo shipment (e.g. created, in_transit, delivered).
            if (! Schema::hasColumn('remote_orders', 'shipping_status')) {
                $table->string('shipping_status', 50)->nullable()->after('label_purchased_at');
            }

            if (! Schema::hasColumn('remote_orders', 'shipping_status_checked_at')) {
                $table->timestamp('shipping_status_checked_at')->nullable()->after('shipping_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('remote_orders', function (Blueprint $table) {
            $columns = [];

            foreach (['shipping_status', 'shipping_status_checked_at'] as $column) {
                if (Schema::hasColumn('remote_orders', $column)) {
                    $columns[] = $column;
                }
            }

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
