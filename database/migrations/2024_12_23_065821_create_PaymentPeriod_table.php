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
        Schema::create('PaymentPeriod', function (Blueprint $table) {
            $table->tinyIncrements('PaymentPeriodId');
            $table->unsignedInteger('ClientId')->default(1)->index('paymentperiod_fk1');
            $table->string('PaymentPeriodName')->unique('paymentperiodname');
            $table->string('PaymentPeriodDescription')->default('');
            $table->unsignedInteger('LanguageId')->default(1)->index('paymentperiod_fk0');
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
        Schema::dropIfExists('PaymentPeriod');
    }
};
