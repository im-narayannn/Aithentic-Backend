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
        Schema::create('ContractLocation', function (Blueprint $table) {
            $table->increments('ContractLocationId');
            $table->unsignedInteger('ContractId');
            $table->unsignedInteger('LocationTypeId')->nullable()->index('contractlocation_fk0');
            $table->enum('ContractLocationStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ContractId', 'LocationTypeId'], 'ContractLocation_contractid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractLocation');
    }
};
