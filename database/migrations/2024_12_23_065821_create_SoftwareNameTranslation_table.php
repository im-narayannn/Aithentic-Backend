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
        Schema::create('SoftwareNameTranslation', function (Blueprint $table) {
            $table->increments('TranslationId');
            $table->string('ScrName')->nullable();
            $table->string('TranslationName')->nullable();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('SoftwareNameTranslation');
    }
};
