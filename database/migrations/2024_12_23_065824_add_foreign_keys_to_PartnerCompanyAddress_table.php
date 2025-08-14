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
        Schema::table('PartnerCompanyAddress', function (Blueprint $table) {
            $table->foreign(['CompanyAddressId'], 'CompanyAddress_Id')->references(['CompanyAddressId'])->on('CompanyAddress')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientIdAddedBy'], 'partner_ca_clientid')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CreatedBy'], 'partner_ca_createdby')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['UpdatedBy'], 'partner_ca_updatedby')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['PartnerId'], 'Partner_Id')->references(['PartnerId'])->on('Partner')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('PartnerCompanyAddress', function (Blueprint $table) {
            $table->dropForeign('CompanyAddress_Id');
            $table->dropForeign('partner_ca_clientid');
            $table->dropForeign('partner_ca_createdby');
            $table->dropForeign('partner_ca_updatedby');
            $table->dropForeign('Partner_Id');
        });
    }
};
