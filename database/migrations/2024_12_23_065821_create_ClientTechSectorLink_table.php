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
        Schema::create('ClientTechSectorLink', function (Blueprint $table) {
            $table->increments('ClientTechSectorLinkId');
            $table->unsignedInteger('TechSectorId')->default(1)->index('clienttechsectorlink_techsector');
            $table->unsignedInteger('ClientId')->default(1)->index('clienttechsectorlink_fk1');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientTechSectorLink');
    }
};
