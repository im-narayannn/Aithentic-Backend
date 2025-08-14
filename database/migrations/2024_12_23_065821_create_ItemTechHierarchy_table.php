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
        Schema::create('ItemTechHierarchy', function (Blueprint $table) {
            $table->increments('ItemTechHierarchyId');
            $table->unsignedInteger('ItemTechChildId')->nullable()->index('itemtechhierarchy_fk1');
            $table->unsignedInteger('ItemTechParentId')->nullable()->index('itemtechhierarchy_fk2');
            $table->unsignedInteger('ClientId')->index('itemtechhierarchy_fk0');
            $table->enum('ItemTechHierarchyStatus', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ItemTechHierarchy');
    }
};
