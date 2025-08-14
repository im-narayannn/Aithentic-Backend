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
        Schema::create('AADMatchedAssetsLogs', function (Blueprint $table) {
            $table->integer('Id', true);
            $table->unsignedInteger('ClientId');
            $table->string('OCS_TAG');
            $table->unsignedInteger('OCS_HARDWARE_ID');
            $table->string('OCS_MacAddress')->nullable();
            $table->string('OCS_IPAddress')->nullable();
            $table->string('OCS_SerialNumber')->nullable();
            $table->string('OCS_HostName')->nullable();
            $table->enum('OCS_Type', ['AgentInstalled', 'IP', 'SNMP']);
            $table->unsignedInteger('OCS_EI');
            $table->unsignedInteger('System_ItemTechId');
            $table->string('System_MacAddress')->nullable();
            $table->string('System_SerialNumber')->nullable();
            $table->string('System_HostName')->nullable();
            $table->unsignedInteger('CreatedBy');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('AADMatchedAssetsLogs');
    }
};
