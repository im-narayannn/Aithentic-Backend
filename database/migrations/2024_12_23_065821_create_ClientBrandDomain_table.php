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
        Schema::create('ClientBrandDomain', function (Blueprint $table) {
            $table->increments('ClientBrandDomainId');
            $table->unsignedInteger('ClientId')->index('ClientBrandDomain_clientid');
            $table->unsignedInteger('BrandId')->index('ClientBrandDomain_brandid');
            $table->unsignedInteger('CompanyDomainId')->index('companydomainid');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->timestamp('CreatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ClientId', 'BrandId', 'CompanyDomainId'], 'unique_client_brand_domain_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientBrandDomain');
    }
};
