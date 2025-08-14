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
        Schema::table('CompanyBrand', function (Blueprint $table) {
            $table->foreign(['BrandId'], 'CompanyBrand_Brand')->references(['BrandId'])->on('Brand')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CompanyId'], 'CompanyBrand_Company')->references(['CompanyId'])->on('Company')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CompanyBrand', function (Blueprint $table) {
            $table->dropForeign('CompanyBrand_Brand');
            $table->dropForeign('CompanyBrand_Company');
        });
    }
};
