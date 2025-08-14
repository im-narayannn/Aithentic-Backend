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
        Schema::create('LifeCycleStatus', function (Blueprint $table) {
            $table->increments('LifeCycleStatusId');
            $table->unsignedInteger('TechTypesId')->index('lifecyclemetadata_fk0');
            $table->unsignedInteger('ClientID')->index('lifecyclemetadata_fk1');
            $table->string('LifeCycleStatusName', 100);
            $table->string('LifeCycleDescription');
            $table->enum('LifeCycleStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->index('lifecyclestatus_fk0')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->string('CreatedBy', 50)->nullable();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->string('UpdatedBy', 50)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('LifeCycleStatus');
    }
};
