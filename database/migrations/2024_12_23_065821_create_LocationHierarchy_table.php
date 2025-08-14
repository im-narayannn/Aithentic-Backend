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
        Schema::create('LocationHierarchy', function (Blueprint $table) {
            $table->increments('LocationHierarchyId');
            $table->unsignedInteger('AddressBookParentId')->nullable()->index('fk_locationhierarchy_locationparent');
            $table->unsignedInteger('AddressBookChildId')->nullable()->index('fk_locationhierarchy_locationchild');
            $table->unsignedInteger('ClientId')->index('fk_locationhierarchy_client');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active');
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->unsignedInteger('CreatedBy')->nullable()->index('fk_locationhierarchy_createdby');
            $table->unsignedInteger('UpdatedBy')->nullable()->index('fk_locationhierarchy_updatedby');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('LocationHierarchy');
    }
};
