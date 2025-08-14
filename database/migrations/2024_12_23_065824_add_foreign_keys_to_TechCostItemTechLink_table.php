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
        Schema::table('TechCostItemTechLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'TechCostItemTechLink_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ItemTechId'], 'TechCostItemTechLink_fk2')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechCostId'], 'TechCostItemTechLink_fk3')->references(['TechCostId'])->on('TechCost')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechCostItemTechLink', function (Blueprint $table) {
            $table->dropForeign('TechCostItemTechLink_fk1');
            $table->dropForeign('TechCostItemTechLink_fk2');
            $table->dropForeign('TechCostItemTechLink_fk3');
        });
    }
};
