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
        Schema::table('TechTypeCostTypeLink', function (Blueprint $table) {
            $table->foreign(['CostTypeId'], 'TechTypeCostTypeLink_fk0')->references(['CostTypeId'])->on('CostType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechTypesId'], 'TechTypeCostTypeLink_fk1')->references(['TechTypesId'])->on('TechTypes')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'TechTypeCostTypeLink_fk2')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechTypeCostTypeLink', function (Blueprint $table) {
            $table->dropForeign('TechTypeCostTypeLink_fk0');
            $table->dropForeign('TechTypeCostTypeLink_fk1');
            $table->dropForeign('TechTypeCostTypeLink_fk2');
        });
    }
};
