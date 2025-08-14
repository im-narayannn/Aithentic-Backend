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
        Schema::create('TechTypes', function (Blueprint $table) {
            $table->increments('TechTypesId');
            $table->integer('ClientId')->default(1);
            $table->string('TechType')->default('')->unique('techtype');
            $table->string('TechTypeDescription')->default('');
            $table->unsignedInteger('LanguageId')->default(1)->index('techtypes_fk0');
            $table->enum('TechTypesStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->date('ExpireDt')->default('9999-01-01');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechTypes');
    }
};
