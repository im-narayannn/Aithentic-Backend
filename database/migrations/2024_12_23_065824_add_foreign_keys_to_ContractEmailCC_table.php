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
        Schema::table('ContractEmailCC', function (Blueprint $table) {
            $table->foreign(['CompanyContactId'], 'CompanyContactId')->references(['CompanyContactId'])->on('CompanyContact')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractId'], 'ContractId')->references(['ContractId'])->on('Contract')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['UserId'], 'UserId')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractEmailCC', function (Blueprint $table) {
            $table->dropForeign('CompanyContactId');
            $table->dropForeign('ContractId');
            $table->dropForeign('UserId');
        });
    }
};
