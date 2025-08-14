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
        Schema::table('ClientBrandAddress', function (Blueprint $table) {
            $table->foreign(['BrandId'], 'ClientBrandAddress_Brand')->references(['BrandId'])->on('Brand')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'ClientBrandAddress_Client')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CompanyAddressId'], 'ClientBrandAddress_CompanyAddress')->references(['CompanyAddressId'])->on('CompanyAddress')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientBrandAddress', function (Blueprint $table) {
            $table->dropForeign('ClientBrandAddress_Brand');
            $table->dropForeign('ClientBrandAddress_Client');
            $table->dropForeign('ClientBrandAddress_CompanyAddress');
        });
    }
};
