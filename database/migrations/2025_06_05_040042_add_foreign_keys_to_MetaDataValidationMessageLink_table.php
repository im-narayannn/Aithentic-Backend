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
        Schema::table('MetaDataValidationMessageLink', function (Blueprint $table) {
            $table->foreign(['MetaDataAssetTempId'], 'fk_metadatavalidationmessage_assettemp')->references(['MetaDataAssetTempId'])->on('MetaDataAssetTemp')->onUpdate('no action')->onDelete('no action');
            $table->foreign(['AssetValidationMessageId'], 'fk_metadatavalidationmessage_message')->references(['AssetValidationMessageId'])->on('AssetValidationMessage')->onUpdate('no action')->onDelete('no action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('MetaDataValidationMessageLink', function (Blueprint $table) {
            $table->dropForeign('fk_metadatavalidationmessage_assettemp');
            $table->dropForeign('fk_metadatavalidationmessage_message');
        });
    }
};
