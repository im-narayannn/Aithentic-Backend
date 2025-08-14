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
        Schema::table('ContractLocation', function (Blueprint $table) {
            $table->foreign(['LocationTypeId'], 'ContractLocation_fk0')->references(['LocationTypeId'])->on('LocationType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractId'], 'ContractLocation_fk1')->references(['ContractId'])->on('Contract')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractLocation', function (Blueprint $table) {
            $table->dropForeign('ContractLocation_fk0');
            $table->dropForeign('ContractLocation_fk1');
        });
    }
};
