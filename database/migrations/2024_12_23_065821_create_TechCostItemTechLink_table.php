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
        Schema::create('TechCostItemTechLink', function (Blueprint $table) {
            $table->increments('TechCostItemTechLinkId');
            $table->unsignedInteger('ClientId')->index('techcostitemtechlink_fk1');
            $table->unsignedInteger('ItemTechId');
            $table->unsignedInteger('TechCostId')->index('techcostitemtechlink_fk3');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ItemTechId', 'TechCostId'], 'TechCostItemTechLink_itemtechid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechCostItemTechLink');
    }
};
