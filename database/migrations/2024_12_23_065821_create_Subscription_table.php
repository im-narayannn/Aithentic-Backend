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
        Schema::create('Subscription', function (Blueprint $table) {
            $table->increments('SubscriptionId');
            $table->unsignedInteger('PlanSlotId')->nullable()->index('subscription_fk1');
            $table->unsignedInteger('PlanId')->nullable()->index('subscription_fk0');
            $table->integer('MaxAssets')->nullable();
            $table->enum('BillingType', ['Basic Free', 'Monthly', 'Yearly'])->default('Basic Free')->comment('1-Basic Free,2-Monthly,3-Yearly');
            $table->unsignedInteger('CompanyAddressId')->index('subscription_companyaddress');
            $table->double('Price')->nullable();
            $table->string('SubscriptionStripeId')->nullable();
            $table->string('SlotSubscriptionItemStripeId')->nullable();
            $table->string('BasicSubscriptionItemStripeId')->nullable();
            $table->string('CustomerStripeId')->nullable();
            $table->unsignedInteger('CurrencyId')->index('subscriptioncurrency_fk0');
            $table->integer('ExchangeRate');
            $table->unsignedInteger('ClientId')->nullable()->index('subscription_fk2');
            $table->enum('SubscriptionStatus', ['Active', 'Inactive', 'Deleted'])->default('Inactive');
            $table->string('StripeStatus');
            $table->dateTime('TrialEndingDate');
            $table->dateTime('PlanStartDate');
            $table->dateTime('NextBillingDate');
            $table->dateTime('PlanEndDate');
            $table->enum('PaymentMethod', ['Card', 'Bank'])->default('Card')->comment('1-Card,2-Bank');
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Subscription');
    }
};
