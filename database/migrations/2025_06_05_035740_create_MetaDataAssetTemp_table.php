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
        Schema::create('MetaDataAssetTemp', function (Blueprint $table) {
            $table->increments('MetaDataAssetTempId');
            $table->integer('MetaRequestId')->index('fk_meta_request');
            $table->unsignedBigInteger('ValidateBatchId')->nullable();
            $table->unsignedBigInteger('ImportBatchId')->nullable();
            $table->unsignedInteger('ClientId')->index('fk_asset_temp_client');
            $table->string('Brand', 500)->nullable();
            $table->string('Product', 500)->nullable();
            $table->unsignedInteger('TechTypeId')->nullable();
            $table->unsignedInteger('TechGroupId')->nullable();
            $table->enum('ValidationStatus', ['Invalid', 'Validating', 'Valid'])->nullable();
            $table->enum('Status', ['Pending', 'Validated', 'Imported', 'Failed'])->default('Pending');
            $table->string('LocationName')->nullable();
            $table->string('DepartmentName')->nullable();
            $table->string('AssignTo')->nullable();
            $table->string('AssetId')->nullable();
            $table->string('LifeCycleStatus')->nullable();
            $table->string('OrderNumber')->nullable();
            $table->date('PurchaseDate')->nullable();
            $table->date('WarrantyEndDate')->nullable();
            $table->text('Comment')->nullable();
            $table->string('CostType')->nullable();
            $table->string('PaymentPartner')->nullable();
            $table->string('PaymentType')->nullable();
            $table->string('PaymentPeriod')->nullable();
            $table->date('FirstPaymentDate')->nullable();
            $table->date('LastPaymentDate')->nullable();
            $table->date('RenewalDate')->nullable();
            $table->string('BudgetCurrency')->nullable();
            $table->decimal('BudgetPaymentValue', 50)->nullable();
            $table->string('ActualCurrency')->nullable();
            $table->decimal('ActualPaymentValue', 50)->nullable();
            $table->string('CostCenter')->nullable();
            $table->string('Supplier')->nullable();
            $table->string('SupportPartner')->nullable();
            $table->json('DynamicAttributes')->nullable();
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('MetaDataAssetTemp');
    }
};
