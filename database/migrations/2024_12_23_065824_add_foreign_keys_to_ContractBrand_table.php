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
        Schema::table('ContractBrand', function (Blueprint $table) {
            $table->foreign(['BrandId'], 'ContractBrand_Brand')->references(['BrandId'])->on('Brand')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractId'], 'ContractBrand_Contract')->references(['ContractId'])->on('Contract')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractBrand', function (Blueprint $table) {
            $table->dropForeign('ContractBrand_Brand');
            $table->dropForeign('ContractBrand_Contract');
        });
    }
};
