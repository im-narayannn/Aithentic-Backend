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
        Schema::create('MacAddressItemTechLink', function (Blueprint $table) {
            $table->increments('MacAddressItemTechLinkId');
            $table->unsignedInteger('ClientId')->nullable()->index('fk_itemtechmacaddresslink_client');
            $table->unsignedInteger('ItemTechId')->nullable();
            $table->unsignedInteger('MacAddressId')->index('fk_itemtechmacaddresslink_macaddressid');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active');
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();

            $table->unique(['ItemTechId', 'MacAddressId'], 'itemtechid_macaddressid_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('MacAddressItemTechLink');
    }
};
