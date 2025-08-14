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
        Schema::table('ItemTechQRCode', function (Blueprint $table) {
            $table->foreign(['ItemTechId'], 'ItemTechQRCode_ItemTech')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ItemTechQRCode', function (Blueprint $table) {
            $table->dropForeign('ItemTechQRCode_ItemTech');
        });
    }
};
