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
        Schema::table('TechSectorTechGroupLink', function (Blueprint $table) {
            $table->foreign(['TechSectorId'], 'TechSectorTechGroupLink_fk0')->references(['TechSectorId'])->on('TechSector')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechGroupId'], 'TechSectorTechGroupLink_fk1')->references(['TechGroupId'])->on('TechGroup')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechSectorTechGroupLink', function (Blueprint $table) {
            $table->dropForeign('TechSectorTechGroupLink_fk0');
            $table->dropForeign('TechSectorTechGroupLink_fk1');
        });
    }
};
