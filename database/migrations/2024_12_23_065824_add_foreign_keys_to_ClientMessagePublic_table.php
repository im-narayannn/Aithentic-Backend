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
        Schema::table('ClientMessagePublic', function (Blueprint $table) {
            $table->foreign(['ClientMessageId'], 'ClientMessagePublic_ClientMessage')->references(['ClientMessageId'])->on('ClientMessage')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientMessageLinkId'], 'ClientMessagePublic_ClientMessageLink')->references(['ClientMessageLinkId'])->on('ClientMessageLink')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientMessagePublic', function (Blueprint $table) {
            $table->dropForeign('ClientMessagePublic_ClientMessage');
            $table->dropForeign('ClientMessagePublic_ClientMessageLink');
        });
    }
};
