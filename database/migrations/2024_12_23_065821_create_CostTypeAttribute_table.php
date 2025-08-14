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
        Schema::create('CostTypeAttribute', function (Blueprint $table) {
            $table->tinyIncrements('CostTypeAttributeId');
            $table->unsignedInteger('ClientId')->default(1)->index('costtypeattribute_fk0');
            $table->string('CostTypeAttributeName')->unique('costtypeattributename');
            $table->string('CostTypeAttributeDescription', 100)->default('');
            $table->enum('DataType', ['Varchar', 'Decimal', 'DateTime', 'Numeric', 'DropDown', 'Password'])->comment('1-Varchar,2-Decimal,3-DateTime,4-Numeric,5-DropDown,6-Password');
            $table->enum('AttributeType', ['Finance', 'Contract'])->comment('1-Finance,2-Contract');
            $table->string('UnitOfMeasure', 50)->default('');
            $table->unsignedTinyInteger('IsMandatory')->default(1);
            $table->unsignedInteger('LanguageId')->default(1)->index('costtypeattribute_fk1');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->unsignedTinyInteger('max_length')->default(255);
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CostTypeAttribute');
    }
};
