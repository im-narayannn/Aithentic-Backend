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
        Schema::create('CostTypeAttributeLink', function (Blueprint $table) {
            $table->increments('CostTypeAttributeLinkId');
            $table->unsignedInteger('ClientId')->default(0)->index('costtypeattributelink_fk0');
            $table->unsignedTinyInteger('CostTypeId')->default(0)->index('costtypeattributelink_fk1');
            $table->unsignedTinyInteger('CostTypeAttributeId')->default(0)->index('costtypeattributelink_fk2');
            $table->string('ValueList', 400)->nullable();
            $table->unsignedTinyInteger('DisplayOrder')->default(0);
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CostTypeAttributeLink');
    }
};
