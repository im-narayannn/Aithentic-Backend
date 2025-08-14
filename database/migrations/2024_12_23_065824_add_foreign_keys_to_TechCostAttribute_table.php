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
        Schema::table('TechCostAttribute', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'TechCostAttribute_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechCostId'], 'TechCostAttribute_fk1')->references(['TechCostId'])->on('TechCost')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CostTypeAttributeId'], 'TechCostAttribute_fk2')->references(['CostTypeAttributeId'])->on('CostTypeAttribute')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechCostAttribute', function (Blueprint $table) {
            $table->dropForeign('TechCostAttribute_fk0');
            $table->dropForeign('TechCostAttribute_fk1');
            $table->dropForeign('TechCostAttribute_fk2');
        });
    }
};
