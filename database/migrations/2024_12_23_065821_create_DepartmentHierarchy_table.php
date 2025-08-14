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
        Schema::create('DepartmentHierarchy', function (Blueprint $table) {
            $table->increments('DepartmentHierarchyId');
            $table->unsignedInteger('DepartmentChildId')->nullable()->index('fk_departmenthierarchy_departmentchild');
            $table->unsignedInteger('DepartmentParentId')->nullable()->index('fk_departmenthierarchy_departmentparent');
            $table->unsignedInteger('ClientId')->index('fk_departmenthierarchy_client');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active');
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->unsignedInteger('CreatedBy')->nullable()->index('fk_departmenthierarchy_createdby');
            $table->unsignedInteger('UpdatedBy')->nullable()->index('fk_departmenthierarchy_updatedby');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('DepartmentHierarchy');
    }
};
