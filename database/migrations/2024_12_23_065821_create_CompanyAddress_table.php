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
        Schema::create('CompanyAddress', function (Blueprint $table) {
            $table->increments('CompanyAddressId');
            $table->unsignedInteger('CompanyId');
            $table->unsignedInteger('AddressBookId')->index('companyaddresslink_fk1');
            $table->unsignedTinyInteger('AddressTypeId')->default(5)->index('companyaddress_addresstype');
            $table->unsignedInteger('ClientIdAddedBy')->index('companyaddresslink_fk2');
            $table->enum('CompanyAddressStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->unsignedInteger('CreatedBy');
            $table->unsignedInteger('UpdatedBy');

            $table->unique(['CompanyId', 'AddressBookId', 'AddressTypeId'], 'CompanyAddress_companyid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CompanyAddress');
    }
};
