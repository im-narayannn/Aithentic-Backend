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
        Schema::create('ItemTechMacSourceLink', function (Blueprint $table) {
            $table->increments('ItemTechMacSourceLinkId');
            $table->unsignedInteger('DataSourceId')->index('fk_itemtechmacsourcelink_datasourceid');
            $table->unsignedInteger('MacAddressItemTechLinkId')->index('fk_itemtechmacsourcelink_macaddressitemtechlinkid');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active');
            $table->unsignedInteger('CreatedBy')->nullable();
            $table->unsignedInteger('UpdatedBy')->nullable();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ItemTechMacSourceLink');
    }
};
