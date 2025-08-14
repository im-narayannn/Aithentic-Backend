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
        Schema::table('CostType', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'CostType_Client')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['LanguageId'], 'CostType_fk0')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CostType', function (Blueprint $table) {
            $table->dropForeign('CostType_Client');
            $table->dropForeign('CostType_fk0');
        });
    }
};
