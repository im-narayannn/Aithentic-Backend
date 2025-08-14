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
        Schema::table('TechGroup', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'TechGroup_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['LanguageId'], 'TechGroup_Language')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechGroup', function (Blueprint $table) {
            $table->dropForeign('TechGroup_fk0');
            $table->dropForeign('TechGroup_Language');
        });
    }
};
