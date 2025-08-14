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
        Schema::create('CostTypePaymentTypeLink', function (Blueprint $table) {
            $table->increments('CostTypePaymentTypeLinkId');
            $table->unsignedInteger('ClientId')->index('CostTypePaymentTypeLink_fk0');
            $table->unsignedTinyInteger('CostTypeId');
            $table->unsignedTinyInteger('PaymentTypeId')->index('costtypepaymenttypelink_fk2');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');

            $table->unique(['CostTypeId', 'PaymentTypeId'], 'costtypeid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CostTypePaymentTypeLink');
    }
};
