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
        Schema::table('PageSectionLink', function (Blueprint $table) {
            $table->foreign(['PageId'], 'FKPage_Id')->references(['PageId'])->on('Page')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['SectionId'], 'FKSection_Id')->references(['SectionId'])->on('Section')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('PageSectionLink', function (Blueprint $table) {
            $table->dropForeign('FKPage_Id');
            $table->dropForeign('FKSection_Id');
        });
    }
};
