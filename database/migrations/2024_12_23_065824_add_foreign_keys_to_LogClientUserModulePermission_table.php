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
        Schema::table('LogClientUserModulePermission', function (Blueprint $table) {
            $table->foreign(['ClientUserModulePermissionId'], 'LogClientUserModulePermission_fk0')->references(['ClientUserModulePermissionId'])->on('ClientUserModulePermission')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'LogClientUserModulePermission_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('LogClientUserModulePermission', function (Blueprint $table) {
            $table->dropForeign('LogClientUserModulePermission_fk0');
            $table->dropForeign('LogClientUserModulePermission_fk1');
        });
    }
};
