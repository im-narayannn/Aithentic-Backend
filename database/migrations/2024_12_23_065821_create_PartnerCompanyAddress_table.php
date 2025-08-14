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
        Schema::create('PartnerCompanyAddress', function (Blueprint $table) {
            $table->increments('PartnerCompanyAddressId');
            $table->unsignedInteger('PartnerId');
            $table->unsignedInteger('CompanyAddressId')->index('companyaddress_id');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->unsignedInteger('ClientIdAddedBy')->index('partner_ca_clientid');
            $table->unsignedInteger('CreatedBy')->index('partner_ca_createdby');
            $table->unsignedInteger('UpdatedBy')->index('partner_ca_updatedby');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['PartnerId', 'CompanyAddressId', 'ClientIdAddedBy'], 'PartnerCompanyAddress_partnerid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('PartnerCompanyAddress');
    }
};
