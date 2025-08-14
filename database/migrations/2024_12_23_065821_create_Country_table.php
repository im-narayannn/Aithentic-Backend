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
        Schema::create('Country', function (Blueprint $table) {
            $table->integer('CountryId', true);
            $table->string('CountryName', 100);
            $table->string('Sortname', 3)->nullable();
            $table->string('Phonecode', 100);
            $table->integer('ZipCodeLength')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Country');
    }
};
