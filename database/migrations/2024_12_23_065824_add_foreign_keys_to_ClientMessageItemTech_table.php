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
        Schema::table('ClientMessageItemTech', function (Blueprint $table) {
            $table->foreign(['ClientMessageId'], 'ClientMessageId')->references(['ClientMessageId'])->on('ClientMessage')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ItemTechId'], 'ItemTech_Id')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientMessageItemTech', function (Blueprint $table) {
            $table->dropForeign('ClientMessageId');
            $table->dropForeign('ItemTech_Id');
        });
    }
};
