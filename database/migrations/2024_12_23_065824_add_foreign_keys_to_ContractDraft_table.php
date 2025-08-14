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
        Schema::table('ContractDraft', function (Blueprint $table) {
            $table->foreign(['CompanyIdFrom'], 'ContractDraft_ibfk_1')->references(['CompanyId'])->on('Company')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientIdFrom'], 'ContractDraft_ibfk_2')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractDraft', function (Blueprint $table) {
            $table->dropForeign('ContractDraft_ibfk_1');
            $table->dropForeign('ContractDraft_ibfk_2');
        });
    }
};
