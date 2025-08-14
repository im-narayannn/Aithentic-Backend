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
        Schema::create('NotificationMetadata', function (Blueprint $table) {
            $table->increments('NotificationMetadataID');
            $table->string('NotificationName', 100);
            $table->unsignedInteger('NotificationValue');
            $table->string('NotificationUom', 50);
            $table->tinyInteger('NotificationStatus')->default(0);
            $table->timestamp('CreatedAt')->useCurrent();
            $table->string('CreatedBy', 50)->nullable();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->string('UpdatedBy', 50)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('NotificationMetadata');
    }
};
