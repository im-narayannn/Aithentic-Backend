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
        Schema::table('MetaDataAssetTemp', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'fk_asset_temp_client')->references(['ClientId'])->on('Client')->onUpdate('no action')->onDelete('no action');
            $table->foreign(['MetaRequestId'], 'fk_meta_request')->references(['MetaDataAssetCreationId'])->on('MetaDataAssetCreation')->onUpdate('no action')->onDelete('no action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('MetaDataAssetTemp', function (Blueprint $table) {
            $table->dropForeign('fk_asset_temp_client');
            $table->dropForeign('fk_meta_request');
        });
    }
};
