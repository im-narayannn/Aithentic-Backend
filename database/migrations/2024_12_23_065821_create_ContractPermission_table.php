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
        Schema::create('ContractPermission', function (Blueprint $table) {
            $table->increments('ContractPermissionId');
            $table->string('ContractPermissionName', 50)->default('')->unique('contractpermissionname');
            $table->string('ContractPermissionDesc', 50)->default('');
            $table->unsignedInteger('LanguageId')->default(1)->index('contractpermission_fk1');
            $table->enum('ContractPermissionStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractPermission');
    }
};
