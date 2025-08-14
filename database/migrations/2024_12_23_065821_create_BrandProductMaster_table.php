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
        Schema::create('BrandProductMaster', function (Blueprint $table) {
            $table->increments('BrandProductId');
            $table->unsignedInteger('BrandId')->index('BrandProductMaster_brandid');
            $table->string('ProductId')->index('productid');
            $table->unsignedInteger('ClientId')->default(0)->index('brandproductmaster_fk1');
            $table->unsignedInteger('TechGroupId')->default(0)->index('techgroupid');
            $table->unsignedInteger('TechTypesId')->index('techtypesid');
            $table->string('ProductDescription', 500)->nullable()->index('productdescription');
            $table->string('ProductFeatures', 500)->nullable()->index('productfeatures');
            $table->date('ProductCreateDate')->nullable()->index('productcreatedate');
            $table->enum('ProductStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->index('productstatus')->comment('1-Inactive,2-Active,3-Deleted');
            $table->string('ProductDescriptionUpdate', 1000)->nullable();
            $table->date('EndOfLife')->nullable();
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent()->index('BrandProductMaster_updatedat');
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->unsignedInteger('UpdatedBy')->nullable();

            $table->unique(['BrandId', 'ProductId'], 'brandid_2');
            $table->index(['ClientId', 'ProductStatus'], 'client_product_fk');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('BrandProductMaster');
    }
};
