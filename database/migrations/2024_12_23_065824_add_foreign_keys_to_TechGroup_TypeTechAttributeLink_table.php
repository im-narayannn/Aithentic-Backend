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
        Schema::table('TechGroup_TypeTechAttributeLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'TechGroup_TypeTechAttributeLink_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechGroupTypeId'], 'TechGroup_TypeTechAttributeLink_fk1')->references(['TechGroup_TechType_LinkId'])->on('TechGroup_TechType_Link')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechAttributeId'], 'TechGroup_TypeTechAttributeLink_fk2')->references(['TechAttributesId'])->on('TechAttributes')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechGroup_TypeTechAttributeLink', function (Blueprint $table) {
            $table->dropForeign('TechGroup_TypeTechAttributeLink_fk0');
            $table->dropForeign('TechGroup_TypeTechAttributeLink_fk1');
            $table->dropForeign('TechGroup_TypeTechAttributeLink_fk2');
        });
    }
};
