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
        Schema::create('Setting', function (Blueprint $table) {
            $table->increments('SettingId');
            $table->text('Text')->nullable();
            $table->tinyInteger('Type')->nullable()->comment('0=>TermsAndCondition, 1=>PrivacyPolicy');
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
            $table->timestamp('DeletedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Setting');
    }
};
