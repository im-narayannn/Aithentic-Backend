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
        Schema::create('TechTypeTechAttributeLink', function (Blueprint $table) {
            $table->increments('TechTypeTechAttributeLinkId');
            $table->unsignedInteger('ClientId')->default(0)->index('techtypetechattributelink_fk0');
            $table->unsignedInteger('TechTypesId')->default(0)->index('techtypetechattributelink_fk1');
            $table->unsignedInteger('TechAttributeId')->default(0)->index('techtypetechattributelink_fk2');
            $table->unsignedInteger('DisplayOrder')->default(0);
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['TechTypesId', 'TechAttributeId'], 'TechTypeTechAttributeLink_techtypesid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechTypeTechAttributeLink');
    }
};
