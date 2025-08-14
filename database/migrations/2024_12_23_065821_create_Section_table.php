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
        Schema::create('Section', function (Blueprint $table) {
            $table->increments('SectionId');
            $table->string('SectionName', 50)->unique('section_name');
            $table->string('SectionDescription', 1000)->nullable();
            $table->enum('SectionStatus', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Section');
    }
};
