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
        Schema::table('PartnerDomain', function (Blueprint $table) {
            $table->foreign(['PartnerId'], 'PartnerDomain_Partner_fk1')->references(['PartnerId'])->on('Partner')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CompanyDomainId'], 'PartnerDomain_Partner_fk2')->references(['CompanyDomainId'])->on('CompanyDomain')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('PartnerDomain', function (Blueprint $table) {
            $table->dropForeign('PartnerDomain_Partner_fk1');
            $table->dropForeign('PartnerDomain_Partner_fk2');
        });
    }
};
