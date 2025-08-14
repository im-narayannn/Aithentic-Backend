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
        Schema::create('UserRole', function (Blueprint $table) {
            $table->increments('UserRoleId');
            $table->unsignedInteger('ClientRoleId')->index('UserRole_clientid');
            $table->string('UserRoleName')->nullable();
            $table->string('UserRoleDesc', 50);
            $table->enum('UserRoleStatus', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->unsignedInteger('UpdatedBy')->default(1)->index('UserRole_updated_by_user');
            $table->unsignedInteger('CreatedBy')->default(1)->index('UserRole_created_by_user');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('UserRole');
    }
};
