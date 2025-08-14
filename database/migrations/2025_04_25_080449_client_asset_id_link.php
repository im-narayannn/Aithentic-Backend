<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::create('ClientAssetIdLink', function (Blueprint $table) {
            $table->increments('ClientAssetIdLinkId');
            $table->unsignedInteger('ClientId');
            $table->unsignedInteger('LastAssetId');
            $table->unsignedInteger('UpdatedBy');
            $table->unsignedInteger('CreatedBy');
            $table->timestamp('UpdatedAt')->useCurrent()->useCurrentOnUpdate();
            $table->timestamp('CreatedAt')->useCurrent();

            // Unique constraint
            $table->unique('ClientId', 'ClientAssetIdLink_UNIQUE');

            // Foreign key constraint
            $table->foreign('ClientId', 'FK_ClientAssetIdLink_Client')
                ->references('ClientId')->on('Client');

            // Indexes
            $table->index('LastAssetId', 'Idx_LastAssetId');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('ClientAssetIdLink');
    }
};
