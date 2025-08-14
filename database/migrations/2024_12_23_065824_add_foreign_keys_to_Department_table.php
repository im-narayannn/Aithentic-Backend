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
        Schema::table('Department', function (Blueprint $table) {
            $table->foreign(['LanguageId'], 'Department_fk0')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'Department_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('Department', function (Blueprint $table) {
            $table->dropForeign('Department_fk0');
            $table->dropForeign('Department_fk1');
        });
    }
};
