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
        Schema::create('ContractLog', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('ContractId')->index('contractlog_fk0');
            $table->unsignedInteger('ClientIdTo')->default(0);
            $table->unsignedInteger('ClientIdFrom')->default(0);
            $table->unsignedTinyInteger('ContractStatusId');
            $table->unsignedInteger('ContractPermissionId')->index('contractlog_contractpermission');
            $table->string('ContractIdReference', 50)->nullable();
            $table->string('ContractDescription')->default('');
            $table->dateTime('StartDate');
            $table->dateTime('EndDate');
            $table->unsignedInteger('SubscriptionId')->index('contractlog_fk2');
            $table->unsignedInteger('ContractTypeId')->index('contractlog_fk3');
            $table->unsignedInteger('ContractTermId')->index('contractlog_fk4');
            $table->unsignedTinyInteger('ClientFromAuthorized');
            $table->unsignedTinyInteger('ClientFromAcknowledged');
            $table->unsignedTinyInteger('ClientToAuthorized');
            $table->unsignedTinyInteger('ClientToAcknowledged');
            $table->string('Comment')->nullable();
            $table->unsignedInteger('ReceivingUserIdTo')->nullable()->index('contractlog_receivinguser_id');
            $table->unsignedInteger('AcceptingUserIdTo')->nullable()->index('contractlog_acceptinguser_id');
            $table->unsignedInteger('ReceivingCompanyContactIdTo')->nullable()->index('contractlog_companycontact_id');
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent()->index('ContractLog_updatedat');
            $table->date('ExpireDt')->default('9999-01-01');
            $table->timestamp('LogCreatedAt')->useCurrent();
            $table->timestamp('LogUpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->index(['ContractStatusId', 'ContractTypeId'], 'contractlog_contractstatus');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ContractLog');
    }
};
