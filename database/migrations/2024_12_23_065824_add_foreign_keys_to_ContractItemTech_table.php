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
        Schema::table('ContractItemTech', function (Blueprint $table) {
            $table->foreign(['ItemTechId'], 'ContractItemTech_fk1')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractId'], 'ContractItemTech_ibfk_1')->references(['ContractId'])->on('Contract')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractItemTech', function (Blueprint $table) {
            $table->dropForeign('ContractItemTech_fk1');
            $table->dropForeign('ContractItemTech_ibfk_1');
        });
    }
};
