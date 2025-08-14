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
        Schema::create('PaymentType', function (Blueprint $table) {
            $table->tinyIncrements('PaymentTypeId');
            $table->unsignedInteger('ClientId')->default(1)->index('paymenttype_fk1');
            $table->string('PaymentTypeName')->unique('paymenttypename');
            $table->string('PaymentTypeDescription')->default('');
            $table->unsignedInteger('LanguageId')->default(1)->index('paymenttype_fk0');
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
        Schema::dropIfExists('PaymentType');
    }
};
