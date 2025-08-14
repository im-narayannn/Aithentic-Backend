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
        Schema::create('PaymentTypePaymentPeriodLink', function (Blueprint $table) {
            $table->increments('PaymentTypePaymentPeriodLinkId');
            $table->unsignedInteger('ClientId')->default(0)->index('paymenttypepaymentperiodlink_fk0');
            $table->unsignedTinyInteger('PaymentPeriodId')->default(0)->index('paymenttypepaymentperiodlink_fk1');
            $table->unsignedTinyInteger('PaymentTypeId')->default(0)->index('paymenttypepaymentperiodlink_fk2');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('PaymentTypePaymentPeriodLink');
    }
};
