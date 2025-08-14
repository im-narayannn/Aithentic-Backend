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
        Schema::table('ContractLog', function (Blueprint $table) {
            $table->foreign(['AcceptingUserIdTo'], 'ContractLog_AcceptingUser_Id')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ReceivingCompanyContactIdTo'], 'ContractLog_CompanyContact_Id')->references(['CompanyContactId'])->on('CompanyContact')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractId'], 'ContractLog_fk0')->references(['ContractId'])->on('Contract')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ReceivingUserIdTo'], 'ContractLog_ReceivingUser_Id')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractLog', function (Blueprint $table) {
            $table->dropForeign('ContractLog_AcceptingUser_Id');
            $table->dropForeign('ContractLog_CompanyContact_Id');
            $table->dropForeign('ContractLog_fk0');
            $table->dropForeign('ContractLog_ReceivingUser_Id');
        });
    }
};
