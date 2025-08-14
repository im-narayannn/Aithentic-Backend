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
        Schema::table('ClientDeptLink', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ClientDeptLink_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['DepartmentId'], 'ClientDeptLink_fk1')->references(['DepartmentId'])->on('Department')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientDeptLink', function (Blueprint $table) {
            $table->dropForeign('ClientDeptLink_fk0');
            $table->dropForeign('ClientDeptLink_fk1');
        });
    }
};
