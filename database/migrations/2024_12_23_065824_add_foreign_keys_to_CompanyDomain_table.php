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
        Schema::table('CompanyDomain', function (Blueprint $table) {
            $table->foreign(['ClientIdAddedBy'], 'CompanyDomain_Client')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CompanyId'], 'CompanyDomain_Company')->references(['CompanyId'])->on('Company')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CompanyDomain', function (Blueprint $table) {
            $table->dropForeign('CompanyDomain_Client');
            $table->dropForeign('CompanyDomain_Company');
        });
    }
};
