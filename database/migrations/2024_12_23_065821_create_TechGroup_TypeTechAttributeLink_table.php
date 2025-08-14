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
        Schema::create('TechGroup_TypeTechAttributeLink', function (Blueprint $table) {
            $table->increments('TechGroup_TypeTechAttributeLinkId');
            $table->unsignedInteger('ClientId')->default(0)->index('techgroup_typetechattributelink_fk0');
            $table->unsignedInteger('TechGroupTypeId')->default(0)->index('techgroup_typetechattributelink_fk1');
            $table->unsignedInteger('TechAttributeId')->default(0)->index('techgroup_typetechattributelink_fk2');
            $table->string('ValueList', 250)->nullable();
            $table->unsignedInteger('DisplayOrder')->default(0);
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ClientId', 'TechGroupTypeId', 'TechAttributeId'], 'TechGroup_TypeTechAttributeLink_clientid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechGroup_TypeTechAttributeLink');
    }
};
