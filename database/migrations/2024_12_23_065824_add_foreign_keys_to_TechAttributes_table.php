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
        Schema::table('TechAttributes', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'TechAttributes_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechAttributes', function (Blueprint $table) {
            $table->dropForeign('TechAttributes_fk0');
        });
    }
};
