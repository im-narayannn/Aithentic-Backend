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
        Schema::create('ClientBrandAddress', function (Blueprint $table) {
            $table->increments('ClientBrandAddressId');
            $table->unsignedInteger('ClientId')->index('ClientBrandAddress_clientid');
            $table->unsignedInteger('BrandId')->index('ClientBrandAddress_brandid');
            $table->unsignedInteger('CompanyAddressId')->index('companyaddressid');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->timestamp('CreatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ClientId', 'BrandId', 'CompanyAddressId'], 'unique_client_brand_address_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientBrandAddress');
    }
};
