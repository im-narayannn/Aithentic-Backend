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
        Schema::create('PartnerDomain', function (Blueprint $table) {
            $table->increments('PartnerDomainId');
            $table->unsignedInteger('PartnerId');
            $table->unsignedInteger('CompanyDomainId')->index('partnerdomain_partner_fk2');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['PartnerId', 'CompanyDomainId'], 'PartnerDomain_partnerid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('PartnerDomain');
    }
};
