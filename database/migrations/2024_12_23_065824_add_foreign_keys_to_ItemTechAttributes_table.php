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
        Schema::table('ItemTechAttributes', function (Blueprint $table) {
            $table->foreign(['AttributeId'], 'ItemTechAttributes_fk0')->references(['TechAttributesId'])->on('TechAttributes')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ItemTechId'], 'ItemTechAttributes_fk1')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ItemTechAttributes', function (Blueprint $table) {
            $table->dropForeign('ItemTechAttributes_fk0');
            $table->dropForeign('ItemTechAttributes_fk1');
        });
    }
};
