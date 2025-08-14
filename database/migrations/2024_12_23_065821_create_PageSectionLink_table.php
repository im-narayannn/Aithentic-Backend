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
        Schema::create('PageSectionLink', function (Blueprint $table) {
            $table->increments('PageSectionLinkId');
            $table->unsignedInteger('PageId');
            $table->unsignedInteger('SectionId')->index('fksection_id');
            $table->enum('PageSectionLinkStatus', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrent();

            $table->unique(['PageId', 'SectionId'], 'pagesection_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('PageSectionLink');
    }
};
