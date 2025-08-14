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
        Schema::create('ContractSuspend', function (Blueprint $table) {
            $table->tinyIncrements('ContractSuspendId');
            $table->unsignedInteger('ContractId')->index('contractsuspend_contract');
            $table->timestamp('StartDate');
            $table->timestamp('EndDate');
            $table->string('ContractDescription')->default('');
            $table->unsignedInteger('UpdatedBy');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractSuspend');
    }
};
