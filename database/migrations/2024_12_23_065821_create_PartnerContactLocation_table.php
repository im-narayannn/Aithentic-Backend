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
        Schema::create('PartnerContactLocation', function (Blueprint $table) {
            $table->increments('PartnerContactLocationId');
            $table->unsignedInteger('PartnerId');
            $table->unsignedInteger('PartnerContactId');
            $table->unsignedInteger('LocationTypeId');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['PartnerId', 'PartnerContactId', 'LocationTypeId'], 'PartnerContactLocation_partnerid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('PartnerContactLocation');
    }
};
