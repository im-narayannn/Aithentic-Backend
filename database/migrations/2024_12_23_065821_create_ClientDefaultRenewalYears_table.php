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
        Schema::create('ClientDefaultRenewalYears', function (Blueprint $table) {
            $table->increments('ClientDefaultRenewalYearsId');
            $table->unsignedInteger('ClientId')->index('idx_clientid');
            $table->unsignedInteger('TechTypesId')->index('idx_techtypesid');
            $table->unsignedInteger('TechGroupId')->index('idx_techgroupid');
            $table->integer('Years');
            $table->enum('RenewalYearsStatus', ['Active', 'Inactive', 'Deleted'])->nullable()->default('Active');
            $table->unsignedInteger('CreatedBy')->nullable()->index('fk_createdby_clientdefaultrenewalyears');
            $table->unsignedInteger('UpdatedBy')->nullable()->index('fk_updatedby_clientdefaultrenewalyears');
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();

            $table->unique(['ClientId', 'TechTypesId', 'TechGroupId'], 'ClientDefaultRenewalYears_clientid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientDefaultRenewalYears');
    }
};
