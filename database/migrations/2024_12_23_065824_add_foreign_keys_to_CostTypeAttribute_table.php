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
        Schema::table('CostTypeAttribute', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'CostTypeAttribute_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['LanguageId'], 'CostTypeAttribute_fk1')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CostTypeAttribute', function (Blueprint $table) {
            $table->dropForeign('CostTypeAttribute_fk0');
            $table->dropForeign('CostTypeAttribute_fk1');
        });
    }
};
