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
        Schema::create('Industry', function (Blueprint $table) {
            $table->increments('IndustryId');
            $table->string('IndustryCode', 11);
            $table->string('IndustryName', 100);
            $table->integer('ISOCountry')->index('fk_isocountry');
            $table->tinyInteger('SpendPercentageIT');
            $table->enum('IndustryStatus', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Industry');
    }
};
