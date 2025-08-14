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
        Schema::table('ClientTechSectorLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ClientTechSectorLink_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechSectorId'], 'ClientTechSectorLink_TechSector')->references(['TechSectorId'])->on('TechSector')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientTechSectorLink', function (Blueprint $table) {
            $table->dropForeign('ClientTechSectorLink_fk1');
            $table->dropForeign('ClientTechSectorLink_TechSector');
        });
    }
};
