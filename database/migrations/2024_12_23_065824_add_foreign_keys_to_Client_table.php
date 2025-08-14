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
        Schema::table('Client', function (Blueprint $table) {
            $table->foreign(['RoleId'], 'Client_fk0')->references(['ClientRoleId'])->on('ClientRole')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TimeZoneId'], 'TimeZone_Id')->references(['TimeZoneId'])->on('TimeZone')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('Client', function (Blueprint $table) {
            $table->dropForeign('Client_fk0');
            $table->dropForeign('TimeZone_Id');
        });
    }
};
