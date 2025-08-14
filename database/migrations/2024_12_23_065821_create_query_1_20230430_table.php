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
        Schema::create('query_1_20230430', function (Blueprint $table) {
            $table->string('GroupName', 500)->nullable();
            $table->unsignedInteger('TechGroupId')->default(0);
            $table->unsignedInteger('BrandId');
            $table->unsignedInteger('TechTypesId');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('query_1_20230430');
    }
};
