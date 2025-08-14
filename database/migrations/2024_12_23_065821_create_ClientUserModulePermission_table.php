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
        Schema::create('ClientUserModulePermission', function (Blueprint $table) {
            $table->increments('ClientUserModulePermissionId');
            $table->unsignedInteger('UserRoleId')->index('clientusermodulepermission_fk0');
            $table->unsignedInteger('ClientRoleId_drop')->nullable()->index('clientusermodulepermission_fk1');
            $table->unsignedInteger('ModulePermissionId')->index('clientusermodulepermission_fk2');
            $table->enum('Access', ['Disable', 'Action', 'Hide'])->nullable()->default('Action')->comment('1-Disable, 2-Action, 3-Hide');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientUserModulePermission');
    }
};
