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
        Schema::create('PlanSlot', function (Blueprint $table) {
            $table->increments('PlanSlotId');
            $table->integer('MaxAssets');
            $table->double('MonthlyPrice');
            $table->double('AnnualPrice');
            $table->integer('Order');
            $table->unsignedInteger('PlanId')->nullable()->index('planslot_fk0');
            $table->string('ProductId')->nullable();
            $table->string('MonthPriceId')->nullable();
            $table->string('YearPriceId')->nullable();
            $table->enum('PlanSlotStatus', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Inactive');
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('PlanSlot');
    }
};
