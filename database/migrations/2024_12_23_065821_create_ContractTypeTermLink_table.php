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
        Schema::create('ContractTypeTermLink', function (Blueprint $table) {
            $table->unsignedInteger('ContractTypeTermLinkId')->primary();
            $table->unsignedInteger('ContractTypeId')->index('contracttypetermlink_contracttype');
            $table->unsignedInteger('ContractTermId')->index('contracttypetermlink_contractterm');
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
        Schema::dropIfExists('ContractTypeTermLink');
    }
};
