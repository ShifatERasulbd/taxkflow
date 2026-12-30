<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers (Accounting Management). The display name is unique among customers that aren't
 * deleted; that is checked on save, so it's a plain index here and a deleted customer's
 * name can be used again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers')) {
            return;
        }

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('customers')->nullOnDelete();

            // Name and contact
            $table->string('title', 20)->nullable();
            $table->string('first_name', 100)->nullable();
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('suffix', 20)->nullable();
            $table->string('display_name')->index();
            $table->string('company_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('mobile', 50)->nullable();
            $table->string('fax', 50)->nullable();
            $table->string('other', 50)->nullable();
            $table->string('website')->nullable();
            $table->string('cc')->nullable();
            $table->string('bcc')->nullable();

            // Billing address
            $table->string('bill_street1')->nullable();
            $table->string('bill_street2')->nullable();
            $table->string('bill_city', 100)->nullable();
            $table->string('bill_province', 100)->nullable();
            $table->string('bill_postal_code', 20)->nullable();
            $table->string('bill_country', 100)->nullable();

            // Shipping address
            $table->boolean('ship_same_as_billing')->default(true);
            $table->string('ship_street1')->nullable();
            $table->string('ship_street2')->nullable();
            $table->string('ship_city', 100)->nullable();
            $table->string('ship_province', 100)->nullable();
            $table->string('ship_postal_code', 20)->nullable();
            $table->string('ship_country', 100)->nullable();

            // Notes, payments, tax, balance
            $table->text('notes')->nullable();
            $table->string('payment_method', 50)->nullable();
            $table->string('terms', 50)->nullable();
            $table->string('delivery_option', 50)->nullable();
            $table->string('language', 50)->nullable()->default('English');
            $table->string('sales_tax_registration', 100)->nullable();
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->date('opening_balance_date')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
