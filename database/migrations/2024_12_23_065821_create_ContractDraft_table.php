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
        Schema::create('ContractDraft', function (Blueprint $table) {
            $table->increments('ContractDraftId');
            $table->unsignedTinyInteger('IsDynamic')->default(0)->comment('0-Static,1-Dynamic');
            $table->unsignedInteger('CompanyIdFrom')->index('contractdraft_company');
            $table->unsignedInteger('ClientIdFrom')->index('contractdraft_client');
            $table->unsignedInteger('ContractTypeId')->nullable();
            $table->unsignedInteger('CompanyIdTo')->nullable();
            $table->unsignedInteger('ClientIdTo')->nullable();
            $table->text('BrandId')->nullable();
            $table->text('locationId')->nullable();
            $table->unsignedInteger('ContractPermissionId')->nullable();
            $table->text('ItemTechId')->nullable();
            $table->enum('ContractDraftStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->string('ContractDescription')->nullable();
            $table->unsignedInteger('CompanyContactId')->nullable();
            $table->text('ContactPerson')->nullable();
            $table->date('StartDate')->nullable();
            $table->date('EndDate')->nullable();
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->date('ExpireDt')->default('9999-01-01');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractDraft');
    }
};
