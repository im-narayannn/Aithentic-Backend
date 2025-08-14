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
        Schema::create('AddressType', function (Blueprint $table) {
            $table->tinyIncrements('AddressTypeId');
            $table->string('AddressTypeName', 100)->unique('addresstypename');
            $table->enum('AddressTypeStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Active,2-Inactive,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('AddressType');
    }
};
