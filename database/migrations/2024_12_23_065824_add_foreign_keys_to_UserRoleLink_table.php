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
        Schema::table('UserRoleLink', function (Blueprint $table) {
            $table->foreign(['UserId'], 'UserRoleLink_fk0')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['RoleId'], 'UserRoleLink_fk1')->references(['UserRoleId'])->on('UserRole')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('UserRoleLink', function (Blueprint $table) {
            $table->dropForeign('UserRoleLink_fk0');
            $table->dropForeign('UserRoleLink_fk1');
        });
    }
};
