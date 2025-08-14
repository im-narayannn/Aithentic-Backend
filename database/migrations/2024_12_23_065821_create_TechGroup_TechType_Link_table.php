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
        Schema::create('TechGroup_TechType_Link', function (Blueprint $table) {
            $table->increments('TechGroup_TechType_LinkId');
            $table->unsignedInteger('TechGroupId')->default(0)->index('techgroup_techtype_link_fk0');
            $table->unsignedInteger('ClientId')->default(0)->index('techgroup_techtype_link_fk1');
            $table->unsignedInteger('TechTypesId')->default(0)->index('techgroup_techtype_link_fk2');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['TechGroupId', 'TechTypesId'], 'TechGroup_TechType_Link_techgroupid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechGroup_TechType_Link');
    }
};
