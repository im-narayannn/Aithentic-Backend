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
        Schema::create('UserGridState', function (Blueprint $table) {
            $table->integer('UserGridStateId', true);
            $table->integer('ClientId');
            $table->integer('UserId');
            $table->string('GridModule');
            $table->string('GridModuleVersion', 50)->nullable();
            $table->string('UserGridName');
            $table->string('UserGridVersion', 50)->nullable();
            $table->json('State');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted']);
            $table->dateTime('CreatedAt')->useCurrent();
            $table->dateTime('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->dateTime('DeletedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('UserGridState');
    }
};
