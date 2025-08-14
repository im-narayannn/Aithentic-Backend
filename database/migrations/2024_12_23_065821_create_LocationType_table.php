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
        Schema::create('LocationType', function (Blueprint $table) {
            $table->increments('LocationTypeId');
            $table->string('LocationTypeName')->nullable();
            $table->enum('LocationTypeStatus', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active')->comment('1-Active, 2-Inactive, 3-Deleted');
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('LocationType');
    }
};
