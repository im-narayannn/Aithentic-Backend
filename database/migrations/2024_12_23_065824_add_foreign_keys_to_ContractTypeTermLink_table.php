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
        Schema::table('ContractTypeTermLink', function (Blueprint $table) {
            $table->foreign(['ContractTermId'], 'ContractTypeTermLink_ContractTerm')->references(['ContractTermId'])->on('ContractTerm')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractTypeId'], 'ContractTypeTermLink_ContractType')->references(['ContractTypeId'])->on('ContractType')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractTypeTermLink', function (Blueprint $table) {
            $table->dropForeign('ContractTypeTermLink_ContractTerm');
            $table->dropForeign('ContractTypeTermLink_ContractType');
        });
    }
};
