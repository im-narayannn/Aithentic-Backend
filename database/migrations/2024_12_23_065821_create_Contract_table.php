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
        Schema::create('Contract', function (Blueprint $table) {
            $table->increments('ContractId');
            $table->unsignedTinyInteger('IsDynamic')->default(0)->comment('0-No,1-Yes');
            $table->unsignedInteger('CompanyIdTo');
            $table->unsignedInteger('ClientIdTo')->nullable();
            $table->unsignedInteger('CompanyIdFrom');
            $table->unsignedInteger('ClientIdFrom');
            $table->unsignedTinyInteger('ContractStatusId');
            $table->unsignedInteger('ContractPermissionId')->index('contract_contractpermission');
            $table->string('ContractIdReference', 50)->nullable();
            $table->string('ContractDescription')->nullable();
            $table->dateTime('StartDate');
            $table->dateTime('EndDate');
            $table->unsignedInteger('SubscriptionId')->index('contract_fk2');
            $table->unsignedInteger('ContractTypeId')->index('contract_fk3');
            $table->unsignedTinyInteger('ClientFromAuthorized');
            $table->unsignedTinyInteger('ClientFromAcknowledged');
            $table->unsignedTinyInteger('ClientToAuthorized');
            $table->unsignedTinyInteger('ClientToAcknowledged');
            $table->unsignedInteger('ReceivingUserIdTo')->nullable()->index('receivinguser_id');
            $table->unsignedInteger('AcceptingUserIdTo')->nullable()->index('acceptinguser_id');
            $table->unsignedInteger('ReceivingCompanyContactIdTo')->nullable()->index('companycontact_id');
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->date('ExpireDt')->default('9999-01-01');

            $table->index(['ContractStatusId', 'ContractTypeId'], 'contract_contractstatus');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Contract');
    }
};
