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
        Schema::create('ContractBrand', function (Blueprint $table) {
            $table->increments('ContractBrandId');
            $table->unsignedInteger('BrandId')->index('contractbrand_brand');
            $table->unsignedInteger('ContractId');
            $table->enum('ContractBrandStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ContractId', 'BrandId'], 'ContractBrand_contractid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractBrand');
    }
};
