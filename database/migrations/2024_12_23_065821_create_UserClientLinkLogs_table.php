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
        Schema::create('UserClientLinkLogs', function (Blueprint $table) {
            $table->increments('UserClientLinkLogId');
            $table->unsignedInteger('UserClientLinkId')->index('userclientlinkid_fk2');
            $table->unsignedInteger('UserId')->index('userclientlink_fk3');
            $table->unsignedInteger('ClientId')->index('userclientlink_fk4');
            $table->integer('CompanyId')->nullable();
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
        Schema::dropIfExists('UserClientLinkLogs');
    }
};
