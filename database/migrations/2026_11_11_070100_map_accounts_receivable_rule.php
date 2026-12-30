<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Customer opening balances post to the "Accounts receivable" rule. Point it at the chart's
 * receivable account (code 1500, else the first active receivable asset) unless it's already set;
 * it can be changed in Accounting Settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('acc_settings')->where('key', 'map.receivable')->exists()) {
            return;
        }

        $accounts = DB::table('acc_accounts')->where('type', 'asset');
        $id = (clone $accounts)->where('code', '1500')->value('id')
            ?? (clone $accounts)->where('subtype', 'receivable')->where('is_active', true)->orderBy('code')->value('id');

        if ($id) {
            DB::table('acc_settings')->insert([
                'key' => 'map.receivable', 'value' => json_encode((string) $id), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('acc_settings')->where('key', 'map.receivable')->delete();
    }
};
