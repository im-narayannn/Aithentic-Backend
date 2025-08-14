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
        Schema::table('UserClientLinkLogs', function (Blueprint $table) {
            $table->foreign(['UserClientLinkId'], 'UserClientLinkId_fk2')->references(['UserClientLinkId'])->on('UserClientLink')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('UserClientLinkLogs', function (Blueprint $table) {
            $table->dropForeign('UserClientLinkId_fk2');
        });
    }
};
