<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bank details for the ledger accounts that are bank accounts. The account's code, name and
 * active flag stay on acc_accounts; its balance is whatever the journal says. The opening
 * balance is posted as journal "bank:{id}:opening" (Dr bank / Cr owner's equity).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acc_bank_accounts')) return;

        Schema::create('acc_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->unique()->constrained('acc_accounts')->restrictOnDelete();
            $table->string('bank_name', 100);
            $table->string('account_holder', 100)->nullable();
            $table->string('account_number', 50)->nullable();
            $table->string('branch', 100)->nullable();
            $table->string('routing_code', 50)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->date('opening_date');
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_bank_accounts');
    }
};
