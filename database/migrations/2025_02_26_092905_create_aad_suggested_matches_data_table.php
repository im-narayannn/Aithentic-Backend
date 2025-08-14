<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::create('SuggestedMatchesData', function (Blueprint $table) {
            $table->increments('SuggestedMatchesDataId');
            $table->unsignedInteger('JobId');
            $table->unsignedInteger('ClientId');
            $table->string('EntityId', 255);
            $table->unsignedInteger('DataSourceId');
            $table->string('MatchingType', 255);
            $table->string('AgentInstalled', 255)->nullable();
            $table->string('Source_Brand', 255)->nullable();
            $table->string('Source_ConnectedUser', 255)->nullable();
            $table->string('Source_DefaultName', 255)->nullable();
            $table->string('Source_HostName', 255)->nullable();
            $table->string('Source_IpAddress', 255)->nullable();
            $table->string('Source_MacAddress', 255)->nullable();
            $table->string('Source_Manufacturer', 255)->nullable();
            $table->string('Source_ProductDescription', 255)->nullable();
            $table->string('Source_SerialNumber', 255)->nullable();
            $table->string('Source_Subnet', 255)->nullable();
            $table->string('Source_Tag', 255)->nullable();
            $table->string('System_AssetId', 255);
            $table->string('System_AssignedName', 255);
            $table->string('System_Brand', 255);
            $table->string('System_DepartmentName', 255);
            $table->string('System_HostName', 255)->nullable();
            $table->unsignedInteger('System_ItemTechId');
            $table->string('System_LocationName', 255);
            $table->string('System_MacAddress', 255)->nullable();
            $table->string('System_ProductDescription', 255)->nullable();
            $table->string('System_ProductId', 255);
            $table->string('System_SerialNumber', 255)->nullable();
            $table->unsignedInteger('UpdatedBy')->default(1);
            $table->unsignedInteger('CreatedBy')->default(1);
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->foreign('ClientId')->references('ClientId')->on('Client');
            $table->foreign('JobId')->references('Id')->on('SuggestedMatchesMetaData');

            $table->index('ClientId');
            $table->index('DataSourceId');
            $table->index('AgentInstalled');
            $table->index('Source_Brand');
            $table->index('Source_MacAddress');
            $table->index('Source_Subnet');
            $table->index('Source_Tag');
            $table->index('Source_IpAddress');
            $table->index('Source_SerialNumber');
            $table->index('System_Brand');
            $table->index('System_ProductId');
            $table->index('System_DepartmentName');
            $table->index('System_LocationName');
            $table->index('System_ProductDescription');
            $table->index('System_SerialNumber');
            $table->index('System_MacAddress');
            $table->index(['ClientId', 'DataSourceId']);

            $table->unique(['EntityId', 'System_ItemTechId', 'DataSourceId'], 'idx_unique_ei_it_datasource');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('SuggestedMatchesData');
    }
};
