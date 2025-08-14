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
        Schema::create('TechGroupHierarchy', function (Blueprint $table) {
            $table->increments('TechGroupHierarcyId');
            $table->unsignedInteger('TechGroupChildId')->default(0)->index('techgrouphierarchy_fk1');
            $table->unsignedInteger('TechGroupParentId')->nullable()->index('techgrouphierarchy_techgroup2');
            $table->unsignedInteger('ClientId')->default(1)->index('techgrouphierarchy_fk0');
            $table->unsignedInteger('DisplayOrder')->default(0);
            $table->enum('TechGroupHierarchyStatus', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->date('ExpireDt')->default('9999-01-01');

            $table->unique(['TechGroupChildId', 'TechGroupParentId'], 'techgroupchildid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechGroupHierarchy');
    }
};
