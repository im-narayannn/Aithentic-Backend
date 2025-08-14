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
        Schema::create('AddressBook', function (Blueprint $table) {
            $table->increments('AddressBookId');
            $table->unsignedInteger('UserId')->nullable()->index('addressbook_fk0');
            $table->string('BuildingName')->nullable();
            $table->string('BuildingNo')->nullable();
            $table->string('Floor')->nullable();
            $table->string('Room')->nullable();
            $table->string('StreetAddress1')->nullable();
            $table->string('StreetAddress2')->nullable();
            $table->string('City')->nullable();
            $table->string('State')->nullable();
            $table->string('Zip')->nullable();
            $table->string('Country')->nullable();
            $table->unsignedInteger('LocationTypeId')->nullable()->index('addressbook_fk2');
            $table->string('CountryIso')->nullable();
            $table->string('LocationReference')->nullable();
            $table->string('PhoneNumber')->nullable();
            $table->string('CostCenter', 100)->nullable();
            $table->string('IPSubnets', 100)->nullable();
            $table->timestamp('CreatedAt')->nullable()->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->timestamp('DeletedAt')->nullable();
            $table->string('Email')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('AddressBook');
    }
};
