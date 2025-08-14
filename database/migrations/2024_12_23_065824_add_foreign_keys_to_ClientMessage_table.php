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
        Schema::table('ClientMessage', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ClientMessage_Client')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ParentClientMessageId'], 'ClientMessage_ClientMessage')->references(['ClientMessageId'])->on('ClientMessage')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['UserId'], 'ClientMessage_User')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientMessage', function (Blueprint $table) {
            $table->dropForeign('ClientMessage_Client');
            $table->dropForeign('ClientMessage_ClientMessage');
            $table->dropForeign('ClientMessage_User');
        });
    }
};
