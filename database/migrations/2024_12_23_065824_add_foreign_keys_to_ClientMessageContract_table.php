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
        Schema::table('ClientMessageContract', function (Blueprint $table) {
            $table->foreign(['ClientMessageId'], 'ClientMessage_Id')->references(['ClientMessageId'])->on('ClientMessage')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ContractId'], 'Contract_Id')->references(['ContractId'])->on('Contract')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientMessageContract', function (Blueprint $table) {
            $table->dropForeign('ClientMessage_Id');
            $table->dropForeign('Contract_Id');
        });
    }
};
