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
        Schema::table('AddressBook', function (Blueprint $table) {
            $table->foreign(['UserId'], 'AddressBook_fk0')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['LocationTypeId'], 'AddressBook_fk2')->references(['LocationTypeId'])->on('LocationType')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('AddressBook', function (Blueprint $table) {
            $table->dropForeign('AddressBook_fk0');
            $table->dropForeign('AddressBook_fk2');
        });
    }
};
