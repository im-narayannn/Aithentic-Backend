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
        Schema::table('ContractDocument', function (Blueprint $table) {
            $table->foreign(['ContractId'], 'ContractDocument_Contract')->references(['ContractId'])->on('Contract')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractTermId'], 'ContractDocument_ContractTerm')->references(['ContractTermId'])->on('ContractTerm')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractDocument', function (Blueprint $table) {
            $table->dropForeign('ContractDocument_Contract');
            $table->dropForeign('ContractDocument_ContractTerm');
        });
    }
};
