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
        Schema::table('CostTypePaymentTypeLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'CostTypePaymentTypeLink_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CostTypeId'], 'CostTypePaymentTypeLink_fk1')->references(['CostTypeId'])->on('CostType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['PaymentTypeId'], 'CostTypePaymentTypeLink_fk2')->references(['PaymentTypeId'])->on('PaymentType')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CostTypePaymentTypeLink', function (Blueprint $table) {
            $table->dropForeign('CostTypePaymentTypeLink_fk0');
            $table->dropForeign('CostTypePaymentTypeLink_fk1');
            $table->dropForeign('CostTypePaymentTypeLink_fk2');
        });
    }
};
