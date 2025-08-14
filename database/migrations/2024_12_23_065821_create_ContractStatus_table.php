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
        Schema::create('ContractStatus', function (Blueprint $table) {
            $table->tinyIncrements('ContractStatusId');
            $table->string('ContractStatusName', 50)->unique('contracttypeid');
            $table->string('ContractStatusDesc', 50);
            $table->unsignedTinyInteger('IsActive')->default(1);
            $table->unsignedInteger('ClientId')->default(1);
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractStatus');
    }
};
