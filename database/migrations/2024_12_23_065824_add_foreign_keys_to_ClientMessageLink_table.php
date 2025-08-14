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
        Schema::table('ClientMessageLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ClientMessageLink_Client')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientMessageId'], 'ClientMessageLink_ClientMessage')->references(['ClientMessageId'])->on('ClientMessage')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['UserId'], 'ClientMessageLink_User')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientMessageLink', function (Blueprint $table) {
            $table->dropForeign('ClientMessageLink_Client');
            $table->dropForeign('ClientMessageLink_ClientMessage');
            $table->dropForeign('ClientMessageLink_User');
        });
    }
};
