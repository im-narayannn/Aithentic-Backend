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
        Schema::table('ContractType', function (Blueprint $table) {
            $table->foreign(['ClientRoleIdFrom'], 'ContractType_ClientRole1')->references(['ClientRoleId'])->on('ClientRole')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientRoleIdTo'], 'ContractType_ClientRole2')->references(['ClientRoleId'])->on('ClientRole')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'ContractType_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['LanguageId'], 'ContractType_fk1')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractType', function (Blueprint $table) {
            $table->dropForeign('ContractType_ClientRole1');
            $table->dropForeign('ContractType_ClientRole2');
            $table->dropForeign('ContractType_fk0');
            $table->dropForeign('ContractType_fk1');
        });
    }
};
