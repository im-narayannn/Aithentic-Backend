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
        Schema::create('InvoiceLog', function (Blueprint $table) {
            $table->increments('InvoiceLogId');
            $table->unsignedInteger('InvoiceId')->index('fk_invoice_ilog');
            $table->string('InvoiceStripeId', 100);
            $table->string('CustomerStripeId', 100);
            $table->unsignedInteger('ClientId')->index('fk_client_ilog');
            $table->unsignedInteger('SubscriptionId')->index('fk_subscription_ilog');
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
        Schema::dropIfExists('InvoiceLog');
    }
};
