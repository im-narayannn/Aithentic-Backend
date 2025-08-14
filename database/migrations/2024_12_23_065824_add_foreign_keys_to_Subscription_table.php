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
        Schema::table('Subscription', function (Blueprint $table) {
            $table->foreign(['PlanId'], 'Subscription_fk0')->references(['PlanId'])->on('Plan')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['PlanSlotId'], 'Subscription_fk1')->references(['PlanSlotId'])->on('PlanSlot')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'Subscription_fk2')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CompanyAddressId'], 'Subscription_ibfk_1')->references(['CompanyAddressId'])->on('CompanyAddress')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CurrencyId'], 'SubscriptionCurrency_fk0')->references(['CurrencyId'])->on('Currency')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('Subscription', function (Blueprint $table) {
            $table->dropForeign('Subscription_fk0');
            $table->dropForeign('Subscription_fk1');
            $table->dropForeign('Subscription_fk2');
            $table->dropForeign('Subscription_ibfk_1');
            $table->dropForeign('SubscriptionCurrency_fk0');
        });
    }
};
