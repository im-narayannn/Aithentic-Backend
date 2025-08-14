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
        Schema::create('TechCost', function (Blueprint $table) {
            $table->increments('TechCostId');
            $table->unsignedInteger('ClientId')->index('itemtechcost_fk1');
            $table->unsignedTinyInteger('CostTypeId')->nullable()->index('itemtechcost_fk2');
            $table->unsignedTinyInteger('PaymentTypeId')->nullable()->index('itemtechcost_fk3');
            $table->unsignedTinyInteger('PaymentPeriodId')->nullable()->index('itemtechcost_fk4');
            $table->date('FirstPaymentDate')->nullable();
            $table->date('LastPaymentDate')->nullable();
            $table->decimal('BudgetPaymentValue', 12)->nullable();
            $table->decimal('LastActualPaymentValue', 12)->nullable();
            $table->unsignedInteger('ActualPaymentCurrencyID')->nullable()->index('itemtechcost_fk5');
            $table->unsignedInteger('BudgetCurrencyID')->nullable()->index('itemtechcost_fk6');
            $table->date('RenewalDate')->nullable();
            $table->unsignedInteger('PaymentPartnerId')->nullable()->index('itemtechcost_fk7');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechCost');
    }
};
