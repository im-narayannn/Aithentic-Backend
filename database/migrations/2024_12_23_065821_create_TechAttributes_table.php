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
        Schema::create('TechAttributes', function (Blueprint $table) {
            $table->increments('TechAttributesId');
            $table->unsignedInteger('ClientId')->default(0)->index('techattributes_fk0');
            $table->string('AttributeName')->unique('attributename');
            $table->string('TechAttributeDescription', 100)->default('');
            $table->enum('DataType', ['Varchar', 'Decimal', 'DateTime', 'Numeric', 'DropDown'])->comment('1-Varchar,2-Decimal,3-DateTime,4-Numeric,5-DropDown');
            $table->string('UnitOfMeasure', 50)->nullable()->default('');
            $table->unsignedTinyInteger('IsMandatory')->default(0);
            $table->enum('TechAttributesStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->unsignedTinyInteger('max_length')->default(255);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechAttributes');
    }
};
