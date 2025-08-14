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
        Schema::table('TechTypeTechAttributeLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'TechTypeTechAttributeLink_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechTypesId'], 'TechTypeTechAttributeLink_fk1')->references(['TechTypesId'])->on('TechTypes')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechAttributeId'], 'TechTypeTechAttributeLink_fk2')->references(['TechAttributesId'])->on('TechAttributes')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechTypeTechAttributeLink', function (Blueprint $table) {
            $table->dropForeign('TechTypeTechAttributeLink_fk0');
            $table->dropForeign('TechTypeTechAttributeLink_fk1');
            $table->dropForeign('TechTypeTechAttributeLink_fk2');
        });
    }
};
