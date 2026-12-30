<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $syncTables = ['purchases', 'retail_sales'];

    private array $syncColumns = [
        'quickbooks_sync_status',
        'quickbooks_synced_at',
        'quickbooks_txn_id',
        'quickbooks_last_error',
    ];

    public function up(): void
    {
        foreach ($this->syncTables as $tableName) {
            $columns = array_values(array_filter(
                $this->syncColumns,
                fn ($column) => Schema::hasColumn($tableName, $column)
            ));

            if (! empty($columns)) {
                Schema::table($tableName, function (Blueprint $table) use ($columns) {
                    $table->dropColumn($columns);
                });
            }
        }

        Schema::dropIfExists('quickbooks__tokens');
    }

    public function down(): void
    {
        if (! Schema::hasTable('quickbooks__tokens')) {
            Schema::create('quickbooks__tokens', function (Blueprint $table) {
                $table->id();
                $table->string('realm_id')->unique();
                $table->text('access_token');
                $table->text('refresh_token');
                $table->dateTime('access_token_expires_at');
                $table->dateTime('refresh_token_expires_at');
                $table->timestamps();
            });
        }

        foreach ($this->syncTables as $tableName) {
            if (! Schema::hasColumn($tableName, 'quickbooks_sync_status')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('quickbooks_sync_status', 30)->nullable()->after('note');
                    $table->timestamp('quickbooks_synced_at')->nullable()->after('quickbooks_sync_status');
                    $table->string('quickbooks_txn_id')->nullable()->after('quickbooks_synced_at');
                    $table->text('quickbooks_last_error')->nullable()->after('quickbooks_txn_id');
                });
            }
        }
    }
};
