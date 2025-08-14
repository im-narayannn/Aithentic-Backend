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
        Schema::create('ItemTechLog', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('ClientId')->default(1)->index('itemtechchangelog_fk1');
            $table->unsignedInteger('ItemTechId')->index('itemtechchangelog_fk0');
            $table->string('ItemTechStatus')->nullable();
            $table->text('OldValue')->nullable();
            $table->integer('OldEntityId')->nullable();
            $table->text('NewValue');
            $table->integer('NewEntityId')->nullable();
            $table->string('AreaChanged');
            $table->unsignedTinyInteger('IsUpdate')->default(1);
            $table->string('Comment')->nullable();
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->string('AssignedTo')->nullable();
            $table->string('Department')->nullable();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->unsignedInteger('UpdatedBy');
            $table->timestamp('LogUpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->timestamp('LogCreatedAt')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ItemTechLog');
    }
};
