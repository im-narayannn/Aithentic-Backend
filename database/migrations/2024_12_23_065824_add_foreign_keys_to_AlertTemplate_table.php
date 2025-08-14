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
        Schema::table('AlertTemplate', function (Blueprint $table) {
            $table->foreign(['AlertSourceTypeId'], 'AlertTemplate_AlertSourceType')->references(['AlertSourceTypeId'])->on('AlertSourceType')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('AlertTemplate', function (Blueprint $table) {
            $table->dropForeign('AlertTemplate_AlertSourceType');
        });
    }
};
