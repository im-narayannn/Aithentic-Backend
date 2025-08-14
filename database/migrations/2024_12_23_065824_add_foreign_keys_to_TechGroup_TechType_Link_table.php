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
        Schema::table('TechGroup_TechType_Link', function (Blueprint $table) {
            $table->foreign(['TechGroupId'], 'TechGroup_TechType_Link_fk0')->references(['TechGroupId'])->on('TechGroup')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'TechGroup_TechType_Link_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechTypesId'], 'TechGroup_TechType_Link_fk2')->references(['TechTypesId'])->on('TechTypes')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechGroup_TechType_Link', function (Blueprint $table) {
            $table->dropForeign('TechGroup_TechType_Link_fk0');
            $table->dropForeign('TechGroup_TechType_Link_fk1');
            $table->dropForeign('TechGroup_TechType_Link_fk2');
        });
    }
};
