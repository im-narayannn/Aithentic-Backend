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
        Schema::create('MatchedAssets', function (Blueprint $table) {
            $table->increments('MatchedAssetsID');
            $table->unsignedInteger('ClientId')->index('fk_matchedassets_client');
            $table->unsignedInteger('ItemTechId');
            $table->string('EntityId');
            $table->unsignedInteger('DataSourceId')->index('fk_matchedassets_datasource');
            $table->string('MatchedMethod', 50)->nullable();
            $table->enum('MatchType', ['Matched', 'Created'])->default('Matched');
            $table->enum('MatchedAssetsStatus', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active')->comment('1->Active,2->Inactive,3->Deleted');
            $table->timestamp('DeletedAt')->nullable();
            $table->unsignedInteger('CreatedBy')->default(1);
            $table->unsignedInteger('UpdatedBy')->default(1);
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();

            $table->unique(['ItemTechId', 'EntityId', 'DataSourceId'], 'idx_unique_itemtech_entity_datasource');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('MatchedAssets');
    }
};
