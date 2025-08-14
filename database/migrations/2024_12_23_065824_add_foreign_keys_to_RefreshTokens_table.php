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
        Schema::table('RefreshTokens', function (Blueprint $table) {
            $table->foreign(['UserId'], 'FK_UserId')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('RefreshTokens', function (Blueprint $table) {
            $table->dropForeign('FK_UserId');
        });
    }
};
