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
        Schema::create('Plan', function (Blueprint $table) {
            $table->increments('PlanId');
            $table->string('PlanName');
            $table->unsignedInteger('MaxAssets');
            $table->unsignedInteger('PlanTypeId')->nullable()->index('plan_fk0');
            $table->enum('IsStripeEnabled', ['Yes', 'No'])->nullable()->default('Yes');
            $table->integer('Trial');
            $table->unsignedInteger('ClientRoleId')->nullable()->index('planclientrole_fk0');
            $table->string('ProductId')->nullable();
            $table->double('MonthPrice');
            $table->double('YearPrice');
            $table->string('MonthPriceId')->nullable();
            $table->string('YearPriceId')->nullable();
            $table->text('Content')->nullable();
            $table->enum('PlanStatus', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Inactive');
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->unsignedInteger('DisplayOrder')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Plan');
    }
};
