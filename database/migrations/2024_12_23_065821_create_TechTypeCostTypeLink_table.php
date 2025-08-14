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
        Schema::create('TechTypeCostTypeLink', function (Blueprint $table) {
            $table->increments('TechTypeCostTypeLinkId');
            $table->unsignedInteger('ClientId')->default(1)->index('techtypecosttypelink_fk2');
            $table->unsignedInteger('TechTypesId')->index('techtypecosttypelink_fk0');
            $table->unsignedTinyInteger('CostTypeId')->index('techtypecosttypelink_fk1');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechTypeCostTypeLink');
    }
};
