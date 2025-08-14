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
        Schema::create('ContractItemTech', function (Blueprint $table) {
            $table->increments('ContractItemTechId');
            $table->unsignedInteger('ItemTechId')->index('contractitemtech_fk1');
            $table->unsignedInteger('ContractId');
            $table->enum('ContractItemTechStatus', ['Active', 'Inactive', 'Deleted', 'Pending Inactive'])->default('Active')->comment('Active,Inactive,Deleted,Pending Inactive');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ContractId', 'ItemTechId'], 'ContractItemTech_contractid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractItemTech');
    }
};
