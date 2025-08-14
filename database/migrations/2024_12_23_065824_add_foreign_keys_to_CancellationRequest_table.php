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
        Schema::table('CancellationRequest', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'CancellationRequest_ibfk_1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CancellationRequest', function (Blueprint $table) {
            $table->dropForeign('CancellationRequest_ibfk_1');
        });
    }
};
