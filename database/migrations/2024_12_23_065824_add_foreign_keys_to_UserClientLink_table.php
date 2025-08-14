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
        Schema::table('UserClientLink', function (Blueprint $table) {
            $table->foreign(['UserId'], 'UserClientLink_fk0')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'UserClientLink_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('UserClientLink', function (Blueprint $table) {
            $table->dropForeign('UserClientLink_fk0');
            $table->dropForeign('UserClientLink_fk1');
        });
    }
};
