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
        Schema::table('CompanyAddress', function (Blueprint $table) {
            $table->foreign(['AddressBookId'], 'CompanyAddress_fk1')->references(['AddressBookId'])->on('AddressBook')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['AddressTypeId'], 'CompanyAddress_ibfk_1')->references(['AddressTypeId'])->on('AddressType')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('CompanyAddress', function (Blueprint $table) {
            $table->dropForeign('CompanyAddress_fk1');
            $table->dropForeign('CompanyAddress_ibfk_1');
        });
    }
};
