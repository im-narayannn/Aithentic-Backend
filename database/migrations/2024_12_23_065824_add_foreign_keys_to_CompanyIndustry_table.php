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
        Schema::table('CompanyIndustry', function (Blueprint $table) {
            $table->foreign(['RevenueCurrencyId'], 'CompanyIndustry_ibfk_1')->references(['CurrencyId'])->on('Currency')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['IndustryId'], 'CompanyIndustry_ibfk_2')->references(['IndustryId'])->on('Industry')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CompanyId'], 'CompanyIndustry_ibfk_3')->references(['CompanyId'])->on('Company')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CompanyIndustry', function (Blueprint $table) {
            $table->dropForeign('CompanyIndustry_ibfk_1');
            $table->dropForeign('CompanyIndustry_ibfk_2');
            $table->dropForeign('CompanyIndustry_ibfk_3');
        });
    }
};
