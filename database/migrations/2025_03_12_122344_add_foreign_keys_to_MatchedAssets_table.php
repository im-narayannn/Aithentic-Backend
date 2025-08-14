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
        Schema::table('MatchedAssets', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'FK_MatchedAssets_Client')->references(['ClientId'])->on('Client')->onUpdate('no action')->onDelete('no action');
            $table->foreign(['DataSourceId'], 'FK_MatchedAssets_DataSource')->references(['DataSourceId'])->on('DataSource')->onUpdate('no action')->onDelete('no action');
            $table->foreign(['ItemTechId'], 'FK_MatchedAssets_ItemTech')->references(['ItemTechId'])->on('ItemTech')->onUpdate('no action')->onDelete('no action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('MatchedAssets', function (Blueprint $table) {
            $table->dropForeign('FK_MatchedAssets_Client');
            $table->dropForeign('FK_MatchedAssets_DataSource');
            $table->dropForeign('FK_MatchedAssets_ItemTech');
        });
    }
};
