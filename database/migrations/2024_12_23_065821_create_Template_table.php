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
        Schema::create('Template', function (Blueprint $table) {
            $table->increments('TemplateId');
            $table->string('Title')->nullable();
            $table->text('Subject')->nullable();
            $table->text('Message')->nullable();
            $table->string('Type')->nullable();
            $table->enum('TemplateStatus', ['All', 'Active', 'Inactive'])->default('Inactive')->comment('1-All,2-Active,3-Inactive');
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
            $table->timestamp('DeletedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Template');
    }
};
