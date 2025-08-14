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
        Schema::create('MacAddress', function (Blueprint $table) {
            $table->increments('MacAddressId');
            $table->string('MacAddress', 100);
            $table->enum('Type', ['Virtual', 'Physical'])->nullable()->default('Physical');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active');
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();

            $table->unique(['MacAddress', 'Type'], 'macaddress_type_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('MacAddress');
    }
};
