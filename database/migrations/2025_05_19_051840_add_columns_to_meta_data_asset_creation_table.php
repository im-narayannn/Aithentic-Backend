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
        Schema::table('MetaDataAssetCreation', function (Blueprint $table) {
            $table->unsignedInteger('ImportedRecordCount')->nullable();
            $table->unsignedInteger('FailedRecordCount')->nullable();
            $table->string('Checksum', 255)->nullable();
            $table->char('FileId', 36)->unique()->nullable();
            $table->string('FileKey', 512)->nullable();
            $table->string('UploadId', 512)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('MetaDataAssetCreation', function (Blueprint $table) {
            $table->dropColumn([
                'ImportedRecordCount',
                'FailedRecordCount',
                'Checksum',
                'FileId',
                'FileKey',
                'UploadId',
            ]);
        });
    }
};
