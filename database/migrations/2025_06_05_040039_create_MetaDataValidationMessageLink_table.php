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
        Schema::create('MetaDataValidationMessageLink', function (Blueprint $table) {
            $table->increments('MetaDataValidationMessageLinkId');
            $table->unsignedInteger('MetaDataAssetTempId')->index('fk_metadatavalidationmessage_assettemp');
            $table->unsignedInteger('AssetValidationMessageId')->index('fk_metadatavalidationmessage_message');
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('MetaDataValidationMessageLink');
    }
};
