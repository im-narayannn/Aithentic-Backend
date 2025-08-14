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
        Schema::create('TechSectorTechGroupLink', function (Blueprint $table) {
            $table->increments('TechSectorTechGroupLinkId');
            $table->unsignedInteger('TechSectorId')->default(1)->index('techsectortechgrouplink_fk0');
            $table->unsignedInteger('TechGroupId')->default(0)->index('techsectortechgrouplink_fk1');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechSectorTechGroupLink');
    }
};
