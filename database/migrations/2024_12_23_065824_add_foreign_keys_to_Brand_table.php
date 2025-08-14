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
        Schema::table('Brand', function (Blueprint $table) {
            $table->foreign(['AddressBookId'], 'Brand_fk0')->references(['AddressBookId'])->on('AddressBook')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'Brand_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('Brand', function (Blueprint $table) {
            $table->dropForeign('Brand_fk0');
            $table->dropForeign('Brand_fk1');
        });
    }
};
