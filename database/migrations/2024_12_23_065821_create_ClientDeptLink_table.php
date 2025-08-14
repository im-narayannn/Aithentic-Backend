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
        Schema::create('ClientDeptLink', function (Blueprint $table) {
            $table->increments('ClientDeptLinkId');
            $table->unsignedInteger('DepartmentId')->nullable()->index('clientdeptlink_fk1');
            $table->string('CostCenter', 50)->nullable();
            $table->unsignedInteger('ClientId')->nullable()->index('clientdeptlink_fk0');
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
            $table->dateTime('DeletedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientDeptLink');
    }
};
