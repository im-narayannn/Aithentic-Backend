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
        Schema::table('CostTypeAttributeLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'CostTypeAttributeLink_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CostTypeId'], 'CostTypeAttributeLink_fk1')->references(['CostTypeId'])->on('CostType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CostTypeAttributeId'], 'CostTypeAttributeLink_fk2')->references(['CostTypeAttributeId'])->on('CostTypeAttribute')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CostTypeAttributeLink', function (Blueprint $table) {
            $table->dropForeign('CostTypeAttributeLink_fk0');
            $table->dropForeign('CostTypeAttributeLink_fk1');
            $table->dropForeign('CostTypeAttributeLink_fk2');
        });
    }
};
