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
        Schema::table('ContractPermission', function (Blueprint $table) {
            $table->foreign(['LanguageId'], 'ContractPermission_fk1')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContractPermission', function (Blueprint $table) {
            $table->dropForeign('ContractPermission_fk1');
        });
    }
};
