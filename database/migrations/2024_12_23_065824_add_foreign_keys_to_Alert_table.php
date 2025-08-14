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
        Schema::table('Alert', function (Blueprint $table) {
            $table->foreign(['AlertSourceTypeId'], 'Alert_AlertSourceType')->references(['AlertSourceTypeId'])->on('AlertSourceType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'Alert_Client')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['UserId'], 'Alert_User')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('Alert', function (Blueprint $table) {
            $table->dropForeign('Alert_AlertSourceType');
            $table->dropForeign('Alert_Client');
            $table->dropForeign('Alert_User');
        });
    }
};
