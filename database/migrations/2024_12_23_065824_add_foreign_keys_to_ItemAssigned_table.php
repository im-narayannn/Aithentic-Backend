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
        Schema::table('ItemAssigned', function (Blueprint $table) {
            $table->foreign(['UserId'], 'ItemAssigned_fk0')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'ItemAssigned_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ItemAssigned', function (Blueprint $table) {
            $table->dropForeign('ItemAssigned_fk0');
            $table->dropForeign('ItemAssigned_fk1');
        });
    }
};
