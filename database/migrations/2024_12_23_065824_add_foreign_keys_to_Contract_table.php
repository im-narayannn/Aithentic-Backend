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
        Schema::table('Contract', function (Blueprint $table) {
            $table->foreign(['AcceptingUserIdTo'], 'AcceptingUser_Id')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ReceivingCompanyContactIdTo'], 'CompanyContact_Id')->references(['CompanyContactId'])->on('CompanyContact')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractPermissionId'], 'Contract_ContractPermission')->references(['ContractPermissionId'])->on('ContractPermission')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['SubscriptionId'], 'Contract_fk2')->references(['SubscriptionId'])->on('Subscription')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractTypeId'], 'Contract_fk3')->references(['ContractTypeId'])->on('ContractType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ReceivingUserIdTo'], 'ReceivingUser_Id')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('Contract', function (Blueprint $table) {
            $table->dropForeign('AcceptingUser_Id');
            $table->dropForeign('CompanyContact_Id');
            $table->dropForeign('Contract_ContractPermission');
            $table->dropForeign('Contract_fk2');
            $table->dropForeign('Contract_fk3');
            $table->dropForeign('ReceivingUser_Id');
        });
    }
};
