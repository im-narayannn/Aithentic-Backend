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
        Schema::table('ClientUserModulePermission', function (Blueprint $table) {
            $table->foreign(['UserRoleId'], 'ClientUserModulePermission_fk0')->references(['UserRoleId'])->on('UserRole')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientRoleId_drop'], 'ClientUserModulePermission_fk1')->references(['ClientRoleId'])->on('ClientRole')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ModulePermissionId'], 'ClientUserModulePermission_fk2')->references(['ModulePermissionId'])->on('ModulePermission')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientUserModulePermission', function (Blueprint $table) {
            $table->dropForeign('ClientUserModulePermission_fk0');
            $table->dropForeign('ClientUserModulePermission_fk1');
            $table->dropForeign('ClientUserModulePermission_fk2');
        });
    }
};
