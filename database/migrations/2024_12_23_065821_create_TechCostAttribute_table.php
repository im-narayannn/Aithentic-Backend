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
        Schema::create('TechCostAttribute', function (Blueprint $table) {
            $table->increments('TechCostAttributeId');
            $table->unsignedInteger('ClientId')->index('techcostattribute_fk0');
            $table->unsignedInteger('TechCostId');
            $table->unsignedTinyInteger('CostTypeAttributeId')->index('techcostattribute_fk2');
            $table->string('CostTypeAttributeValue', 100)->nullable();
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['TechCostId', 'CostTypeAttributeId'], 'techcostid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechCostAttribute');
    }
};
