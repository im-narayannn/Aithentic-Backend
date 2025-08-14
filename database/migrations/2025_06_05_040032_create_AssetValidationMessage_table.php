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
        Schema::create('AssetValidationMessage', function (Blueprint $table) {
            $table->increments('AssetValidationMessageId');
            $table->string('ColumnName')->nullable();
            $table->string('Message', 500)->nullable();
            $table->enum('Severity', ['Debug', 'Info', 'Warning', 'Error', 'Critical'])->nullable();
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
        Schema::dropIfExists('AssetValidationMessage');
    }
};
