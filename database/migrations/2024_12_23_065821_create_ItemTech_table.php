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
        Schema::create('ItemTech', function (Blueprint $table) {
            $table->increments('ItemTechId');
            $table->unsignedInteger('ClientId')->default(1)->index('techlist_fk0');
            $table->unsignedInteger('BrandProductId')->index('itemtech_fk1');
            $table->unsignedInteger('BrandId')->index('itemtech_fk2');
            $table->unsignedInteger('TechTypesId')->index('itemtech_fk3');
            $table->unsignedInteger('TechGroupId')->index('itemtech_fk4');
            $table->string('AssetId');
            $table->string('PurchaseOrderNo')->nullable();
            $table->date('PurchaseDt')->nullable();
            $table->date('WarrantyEndDt')->nullable();
            $table->unsignedInteger('LifeCycleStatusId')->index('itemtech_fk5');
            $table->date('StatusChangeDt')->nullable();
            $table->unsignedInteger('AddressBookId')->nullable()->index('itemtech_fk6');
            $table->unsignedInteger('DepartmentId')->nullable()->index('itemtech_fk7');
            $table->unsignedInteger('ItemAssignedId')->nullable()->index('itemtech_fk8');
            $table->string('Comment')->nullable();
            $table->unsignedInteger('SupplierId')->nullable()->index('supplierid');
            $table->unsignedInteger('SupportPartnerId')->nullable()->index('supportpartnerid');
            $table->string('CostCenter', 50)->nullable();
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
            $table->enum('ItemTechStatus', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active')->comment('1-Active, 2-Inactive, 3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ItemTech');
    }
};
