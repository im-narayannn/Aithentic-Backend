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
        Schema::create('AlertTemplate', function (Blueprint $table) {
            $table->increments('AlertTemplateId');
            $table->string('Title', 100);
            $table->string('TemplateDesc', 2048)->nullable();
            $table->unsignedInteger('AlertSourceTypeId')->index('alerttemplate_alertsourcetype');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('AlertTemplate');
    }
};
