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
        Schema::table('CompanyClientLink', function (Blueprint $table) {
            $table->foreign(['CompanyId'], 'CompanyClientLink_fk0')->references(['CompanyId'])->on('Company')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'CompanyClientLink_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CompanyClientLink', function (Blueprint $table) {
            $table->dropForeign('CompanyClientLink_fk0');
            $table->dropForeign('CompanyClientLink_fk1');
        });
    }
};
