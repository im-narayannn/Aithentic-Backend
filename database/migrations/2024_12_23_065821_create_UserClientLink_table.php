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
        Schema::create('UserClientLink', function (Blueprint $table) {
            $table->increments('UserClientLinkId');
            $table->unsignedInteger('UserId')->index('userclientlink_fk0');
            $table->unsignedInteger('ClientId')->index('userclientlink_fk1');
            $table->integer('CompanyId')->nullable();
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
            $table->dateTime('DeletedAt')->nullable();

            $table->unique(['UserId', 'ClientId', 'CompanyId'], 'UserClientLink_userid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('UserClientLink');
    }
};
