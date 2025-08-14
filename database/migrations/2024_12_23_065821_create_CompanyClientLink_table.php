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
        Schema::create('CompanyClientLink', function (Blueprint $table) {
            $table->increments('CompanyClientLinkId');
            $table->unsignedInteger('CompanyId')->index('companyclientlink_fk0');
            $table->unsignedInteger('ClientId')->index('companyclientlink_fk1');
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
            $table->dateTime('DeletedAt')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CompanyClientLink');
    }
};
