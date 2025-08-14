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
        Schema::create('BrandTranslationMain', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('SrcBrandId')->nullable();
            $table->string('SrcBrandName')->nullable();
            $table->unsignedInteger('AithBrandId')->nullable();
            $table->string('AithBrandName')->nullable();
            $table->string('EntityName')->nullable()->comment('like publisher');
            $table->enum('DataSource', ['1ws', 'ocs', 'sip', 'other'])->nullable()->comment('1-1ws,2-ocs,3-sip,4-other');
            $table->string('Description')->nullable();
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('BrandTranslationMain');
    }
};
