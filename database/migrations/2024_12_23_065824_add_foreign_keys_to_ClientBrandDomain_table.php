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
        Schema::table('ClientBrandDomain', function (Blueprint $table) {
            $table->foreign(['BrandId'], 'ClientBrandDomain_Brand')->references(['BrandId'])->on('Brand')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'ClientBrandDomain_Client')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CompanyDomainId'], 'ClientBrandDomain_CompanyDomain')->references(['CompanyDomainId'])->on('CompanyDomain')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientBrandDomain', function (Blueprint $table) {
            $table->dropForeign('ClientBrandDomain_Brand');
            $table->dropForeign('ClientBrandDomain_Client');
            $table->dropForeign('ClientBrandDomain_CompanyDomain');
        });
    }
};
