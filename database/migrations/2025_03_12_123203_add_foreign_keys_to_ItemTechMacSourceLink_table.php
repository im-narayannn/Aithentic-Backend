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
        Schema::table('ItemTechMacSourceLink', function (Blueprint $table) {
            $table->foreign(['DataSourceId'], 'FK_ItemTechMacSourceLink_DataSourceId')->references(['DataSourceId'])->on('DataSource')->onUpdate('no action')->onDelete('no action');
            $table->foreign(['MacAddressItemTechLinkId'], 'FK_ItemTechMacSourceLink_MacAddressItemTechLinkId')->references(['MacAddressItemTechLinkId'])->on('MacAddressItemTechLink')->onUpdate('no action')->onDelete('no action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ItemTechMacSourceLink', function (Blueprint $table) {
            $table->dropForeign('FK_ItemTechMacSourceLink_DataSourceId');
            $table->dropForeign('FK_ItemTechMacSourceLink_MacAddressItemTechLinkId');
        });
    }
};
