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
        Schema::table('TechCost', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ItemTechCost_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CostTypeId'], 'ItemTechCost_fk2')->references(['CostTypeId'])->on('CostType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['PaymentTypeId'], 'ItemTechCost_fk3')->references(['PaymentTypeId'])->on('PaymentType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['PaymentPeriodId'], 'ItemTechCost_fk4')->references(['PaymentPeriodId'])->on('PaymentPeriod')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ActualPaymentCurrencyID'], 'ItemTechCost_fk5')->references(['CurrencyId'])->on('Currency')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['BudgetCurrencyID'], 'ItemTechCost_fk6')->references(['CurrencyId'])->on('Currency')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['PaymentPartnerId'], 'ItemTechCost_fk7')->references(['CompanyId'])->on('Company')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechCost', function (Blueprint $table) {
            $table->dropForeign('ItemTechCost_fk1');
            $table->dropForeign('ItemTechCost_fk2');
            $table->dropForeign('ItemTechCost_fk3');
            $table->dropForeign('ItemTechCost_fk4');
            $table->dropForeign('ItemTechCost_fk5');
            $table->dropForeign('ItemTechCost_fk6');
            $table->dropForeign('ItemTechCost_fk7');
        });
    }
};
