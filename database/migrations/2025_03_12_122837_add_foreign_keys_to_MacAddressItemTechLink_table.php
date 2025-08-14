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
        Schema::table('MacAddressItemTechLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'FK_ItemTechMacAddressLink_Client')->references(['ClientId'])->on('Client')->onUpdate('no action')->onDelete('no action');
            $table->foreign(['ItemTechId'], 'FK_ItemTechMacAddressLink_ItemTechId')->references(['ItemTechId'])->on('ItemTech')->onUpdate('no action')->onDelete('no action');
            $table->foreign(['MacAddressId'], 'FK_ItemTechMacAddressLink_MacAddressId')->references(['MacAddressId'])->on('MacAddress')->onUpdate('no action')->onDelete('no action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('MacAddressItemTechLink', function (Blueprint $table) {
            $table->dropForeign('FK_ItemTechMacAddressLink_Client');
            $table->dropForeign('FK_ItemTechMacAddressLink_ItemTechId');
            $table->dropForeign('FK_ItemTechMacAddressLink_MacAddressId');
        });
    }
};
