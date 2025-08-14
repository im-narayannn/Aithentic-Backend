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
        Schema::create('Brand', function (Blueprint $table) {
            $table->increments('BrandId');
            $table->unsignedInteger('AddressBookId')->nullable()->index('brand_fk0');
            $table->string('BrandName', 500)->nullable()->unique('brandname');
            $table->unsignedInteger('ClientId')->default(0)->index('brand_fk1');
            $table->enum('BrandStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Brand');
    }
};
