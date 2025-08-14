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
        Schema::table('TechTypes', function (Blueprint $table) {
            $table->foreign(['LanguageId'], 'TechTypes_fk0')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechTypes', function (Blueprint $table) {
            $table->dropForeign('TechTypes_fk0');
        });
    }
};
