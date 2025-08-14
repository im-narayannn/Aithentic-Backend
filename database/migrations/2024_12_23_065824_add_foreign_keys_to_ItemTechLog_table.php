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
        Schema::table('ItemTechLog', function (Blueprint $table) {
            $table->foreign(['ItemTechId'], 'ItemTechChangeLog_fk0')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'ItemTechChangeLog_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ItemTechLog', function (Blueprint $table) {
            $table->dropForeign('ItemTechChangeLog_fk0');
            $table->dropForeign('ItemTechChangeLog_fk1');
        });
    }
};
