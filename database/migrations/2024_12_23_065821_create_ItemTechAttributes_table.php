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
        Schema::create('ItemTechAttributes', function (Blueprint $table) {
            $table->increments('ItemTechAttributesId');
            $table->unsignedInteger('AttributeId')->index('itemtechattributes_fk0');
            $table->string('TechAttributeValue');
            $table->string('UnitOfMeasure', 50)->nullable();
            $table->unsignedInteger('ItemTechId');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['ItemTechId', 'AttributeId'], 'itemtechid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ItemTechAttributes');
    }
};
