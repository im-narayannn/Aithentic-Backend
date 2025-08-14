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
        Schema::create('LogClientUserModulePermission', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('ClientId')->default(1)->index('logclientusermodulepermission_fk1');
            $table->string('ChangedField');
            $table->unsignedInteger('ClientUserModulePermissionId')->index('logclientusermodulepermission_fk0');
            $table->text('OldValue')->nullable();
            $table->text('NewValue');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('LogUpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->timestamp('LogCreatedAt')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('LogClientUserModulePermission');
    }
};
