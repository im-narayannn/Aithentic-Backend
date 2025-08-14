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
        Schema::create('UserRoleLink', function (Blueprint $table) {
            $table->increments('UserRoleLinkId');
            $table->unsignedInteger('UserId')->nullable()->index('userrolelink_fk0');
            $table->unsignedInteger('RoleId')->nullable()->index('userrolelink_fk1');
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
            $table->timestamp('DeletedAt')->nullable();

            $table->unique(['UserId', 'RoleId'], 'UserRoleLink_userid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('UserRoleLink');
    }
};
