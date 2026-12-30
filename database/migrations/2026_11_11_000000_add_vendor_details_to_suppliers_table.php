<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Suppliers move to Accounting Management and get the full vendor record: contact name parts,
 * extra phone / email fields, a structured address, notes, payment terms, a default expense
 * account and an opening balance (posted as journal "supplier:{id}:opening").
 * `name` stays the display name and `address` stays street address 1, so existing data and the
 * Fabric screens keep working. The old free-text contact person is split into first / last name.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Only the display name is required now, like the vendor form it mirrors
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('company_name')->nullable()->change();
            $table->string('phone')->nullable()->change();
            $table->string('email')->nullable()->change();
            $table->text('address')->nullable()->change();
            $table->string('status')->default('active')->change();
        });

        $has = fn (string $column) => Schema::hasColumn('suppliers', $column);

        Schema::table('suppliers', function (Blueprint $table) use ($has) {
            if (! $has('title')) $table->string('title', 20)->nullable()->after('id');
            if (! $has('first_name')) $table->string('first_name', 100)->nullable()->after('title');
            if (! $has('middle_name')) $table->string('middle_name', 100)->nullable()->after('first_name');
            if (! $has('last_name')) $table->string('last_name', 100)->nullable()->after('middle_name');
            if (! $has('suffix')) $table->string('suffix', 20)->nullable()->after('last_name');

            if (! $has('cc')) $table->string('cc')->nullable()->after('email');
            if (! $has('bcc')) $table->string('bcc')->nullable()->after('cc');
            if (! $has('mobile')) $table->string('mobile', 50)->nullable()->after('bcc');
            if (! $has('fax')) $table->string('fax', 50)->nullable()->after('mobile');
            if (! $has('other_phone')) $table->string('other_phone', 50)->nullable()->after('fax');
            if (! $has('website')) $table->string('website')->nullable()->after('other_phone');

            if (! $has('address_line2')) $table->string('address_line2')->nullable()->after('address');
            if (! $has('city')) $table->string('city', 100)->nullable()->after('address_line2');
            if (! $has('province')) $table->string('province', 100)->nullable()->after('city');
            if (! $has('postal_code')) $table->string('postal_code', 20)->nullable()->after('province');
            if (! $has('country')) $table->string('country', 100)->nullable()->after('postal_code');

            if (! $has('notes')) $table->text('notes')->nullable()->after('country');
            if (! $has('billing_rate')) $table->decimal('billing_rate', 12, 2)->nullable()->after('trade_license');
            if (! $has('terms')) $table->string('terms', 30)->nullable()->after('billing_rate');
            if (! $has('account_no')) $table->string('account_no', 100)->nullable()->after('terms');
            if (! $has('expense_account_id')) {
                $table->foreignId('expense_account_id')->nullable()->after('account_no')->constrained('acc_accounts')->nullOnDelete();
            }
            if (! $has('opening_balance')) $table->decimal('opening_balance', 14, 2)->default(0)->after('expense_account_id');
            if (! $has('opening_balance_date')) $table->date('opening_balance_date')->nullable()->after('opening_balance');
        });

        if ($has('contact_person')) {
            // "Jane Smith" -> first "Jane", last "Smith"; a single word becomes the first name
            DB::table('suppliers')->whereNotNull('contact_person')->where('contact_person', '!=', '')
                ->whereNull('first_name')->whereNull('last_name')->orderBy('id')
                ->each(function ($s) {
                    $parts = preg_split('/\s+/', trim($s->contact_person));
                    $last = count($parts) > 1 ? array_pop($parts) : null;
                    DB::table('suppliers')->where('id', $s->id)->update([
                        'first_name' => mb_substr(implode(' ', $parts), 0, 100),
                        'last_name'  => $last ? mb_substr($last, 0, 100) : null,
                    ]);
                });

            Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn('contact_person'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('suppliers', 'contact_person')) {
            Schema::table('suppliers', fn (Blueprint $table) => $table->string('contact_person')->nullable()->after('trade_license'));
        }

        DB::table('suppliers')->orderBy('id')->each(function ($s) {
            $name = trim(implode(' ', array_filter([$s->first_name, $s->middle_name, $s->last_name])));
            if ($name !== '') DB::table('suppliers')->where('id', $s->id)->update(['contact_person' => $name]);
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_account_id');
            $table->dropColumn([
                'title', 'first_name', 'middle_name', 'last_name', 'suffix',
                'cc', 'bcc', 'mobile', 'fax', 'other_phone', 'website',
                'address_line2', 'city', 'province', 'postal_code', 'country',
                'notes', 'billing_rate', 'terms', 'account_no', 'opening_balance', 'opening_balance_date',
            ]);
        });
    }
};
