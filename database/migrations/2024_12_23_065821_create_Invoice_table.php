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
        Schema::create('Invoice', function (Blueprint $table) {
            $table->increments('InvoiceId');
            $table->string('InvoiceStripeId', 100);
            $table->string('CustomerStripeId', 100);
            $table->unsignedInteger('ClientId')->index('fk_client');
            $table->unsignedInteger('SubscriptionId')->index('fk_subscription');
            $table->string('SubscriptionStripeId', 100);
            $table->decimal('Amount', 11);
            $table->enum('InvoiceStatus', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active');
            $table->string('InvoiceStripeStatus', 50);
            $table->mediumText('InvoiceLink')->nullable();
            $table->string('InvoiceNumber', 50)->nullable();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Invoice');
    }
};
