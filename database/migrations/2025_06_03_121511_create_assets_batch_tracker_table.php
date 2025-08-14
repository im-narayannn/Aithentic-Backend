<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::create('BulkAssetUploadTracker', function (Blueprint $table) {
            $table->increments('BulkAssetUploadTrackerId');
            $table->unsignedInteger('ClientId')->nullable();
            $table->uuid('BatchUUID')->unique();
            $table->integer('TotalRecords')->default(0);
            $table->enum('Status', ['Pending', 'InProgress', 'Completed', 'Failed'])->default('Pending');
            $table->text('FailureReasons')->nullable();

            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->timestamp('UpdatedAt')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();

            $table->foreign('ClientId', 'FK_BulkAssetUploadTracker_Client')
                ->references('ClientId')->on('Client');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('BulkAssetUploadTracker');
    }
};
