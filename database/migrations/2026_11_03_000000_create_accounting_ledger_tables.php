<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Starting chart of accounts. Every account can be renamed, recoded or replaced from the Chart of Accounts page. */
    private array $accounts = [
        ['1000', 'Cash & Bank', 'asset', 'cash'],
        ['1100', 'Stripe Clearing', 'asset', 'clearing'],
        ['1200', 'Amazon Clearing', 'asset', 'clearing'],
        ['1300', 'Inventory', 'asset', 'inventory'],
        ['2000', 'Sales Tax Payable', 'liability', 'tax'],
        ['2100', 'Accounts Payable', 'liability', 'payable'],
        ['3000', "Owner's Equity", 'equity', 'capital'],
        ['3100', "Owner's Drawings", 'equity', 'drawings'],
        ['4000', 'Sales Revenue', 'revenue', 'sales'],
        ['4100', 'Shipping Income', 'revenue', 'sales'],
        ['4900', 'Other Income', 'revenue', 'other_income'],
        ['5000', 'Cost of Goods Sold', 'expense', 'cogs'],
        ['5100', 'Shipping & Postage', 'expense', 'operating'],
        ['5200', 'Payment Processing Fees', 'expense', 'operating'],
        ['5300', 'Marketplace Fees', 'expense', 'operating'],
        ['6000', 'Rent', 'expense', 'operating'],
        ['6100', 'Salaries & Wages', 'expense', 'operating'],
        ['6200', 'Utilities', 'expense', 'operating'],
        ['6300', 'Advertising & Marketing', 'expense', 'operating'],
        ['6400', 'Software & Subscriptions', 'expense', 'operating'],
        ['6500', 'Office Supplies', 'expense', 'operating'],
        ['6600', 'Bank Charges', 'expense', 'operating'],
        ['6900', 'Miscellaneous Expense', 'expense', 'other_expense'],
    ];

    /** Posting rule => account code. Changed later from Accounting Settings. */
    private array $mappings = [
        'cash' => '1000',
        'equity' => '3000',
        'sales' => '4000',
        'shipping_income' => '4100',
        'sales_tax' => '2000',
        'cogs' => '5000',
        'inventory' => '1300',
        'processing_fees' => '5200',
        'marketplace_fees' => '5300',
        'shipping_expense' => '5100',
        'shipping_payable' => '2100',
        'payable' => '2100',
        'clearing.default' => '1100',
        'clearing.amazon' => '1200',
        'clearing.retail' => '1000',
    ];

    public function up(): void
    {
        Schema::create('acc_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->string('type', 20)->index();
            $table->string('subtype', 30)->nullable();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('acc_journals', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('memo');
            $table->string('channel', 30)->nullable()->index();
            // Auto-posted entries carry the source (e.g. "order:12:sale") and a hash of their lines
            $table->string('source_key', 100)->nullable()->index();
            $table->string('signature', 40)->nullable();
            $table->foreignId('reverses_id')->nullable()->constrained('acc_journals')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('acc_journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained('acc_journals')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);

            $table->index(['account_id', 'journal_id']);
        });

        Schema::create('acc_closings', function (Blueprint $table) {
            $table->id();
            $table->date('locked_until');
            $table->string('note')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('acc_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('acc_accounts')->insert(array_map(fn ($a) => [
            'code' => $a[0], 'name' => $a[1], 'type' => $a[2], 'subtype' => $a[3],
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $this->accounts));

        $ids = DB::table('acc_accounts')->pluck('id', 'code');

        $settings = [];
        foreach ($this->mappings as $role => $code) {
            $settings["map.$role"] = $ids[$code];
        }
        $settings['order_statuses'] = ['approved', 'waiting for shipment', 'processing', 'ready for shipment', 'shipped', 'delivered'];
        $settings['purchase_statuses'] = ['approve', 'approved', 'active', 'shipped', 'received'];

        foreach ($settings as $key => $value) {
            DB::table('acc_settings')->insert([
                'key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_settings');
        Schema::dropIfExists('acc_closings');
        Schema::dropIfExists('acc_journal_lines');
        Schema::dropIfExists('acc_journals');
        Schema::dropIfExists('acc_accounts');
    }
};
