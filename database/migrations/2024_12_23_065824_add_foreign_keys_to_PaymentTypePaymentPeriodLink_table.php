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
        Schema::table('PaymentTypePaymentPeriodLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'PaymentTypePaymentPeriodLink_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['PaymentPeriodId'], 'PaymentTypePaymentPeriodLink_fk1')->references(['PaymentPeriodId'])->on('PaymentPeriod')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['PaymentTypeId'], 'PaymentTypePaymentPeriodLink_fk2')->references(['PaymentTypeId'])->on('PaymentType')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('PaymentTypePaymentPeriodLink', function (Blueprint $table) {
            $table->dropForeign('PaymentTypePaymentPeriodLink_fk0');
            $table->dropForeign('PaymentTypePaymentPeriodLink_fk1');
            $table->dropForeign('PaymentTypePaymentPeriodLink_fk2');
        });
    }
};
