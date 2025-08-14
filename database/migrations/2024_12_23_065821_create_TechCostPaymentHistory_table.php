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
        Schema::create('TechCostPaymentHistory', function (Blueprint $table) {
            $table->increments('TechCostPaymentHistoryId');
            $table->unsignedInteger('ClientId')->index('techcostpaymenthistory_fk0');
            $table->unsignedInteger('TechCostId')->index('techcostpaymenthistory_fk1');
            $table->date('PaymentDate');
            $table->decimal('PaymentAmount', 7);
            $table->unsignedInteger('CurrencyId')->default(1);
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
        Schema::dropIfExists('TechCostPaymentHistory');
    }
};
