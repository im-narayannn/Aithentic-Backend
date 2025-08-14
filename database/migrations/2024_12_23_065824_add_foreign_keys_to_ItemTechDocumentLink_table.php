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
        Schema::table('ItemTechDocumentLink', function (Blueprint $table) {
            $table->foreign(['ItemTechId'], 'ItemTechDocumentLink_fk0')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ItemTechDocumentLink', function (Blueprint $table) {
            $table->dropForeign('ItemTechDocumentLink_fk0');
        });
    }
};
