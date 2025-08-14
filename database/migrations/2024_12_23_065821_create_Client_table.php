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
        Schema::create('Client', function (Blueprint $table) {
            $table->increments('ClientId');
            $table->unsignedInteger('RoleId')->index('client_fk0');
            $table->boolean('ProfileComplete')->default(false)->comment('0=>Incomplete, 1=>Complete');
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
            $table->dateTime('DeletedAt')->nullable();
            $table->tinyInteger('AssetIdConfig')->nullable();
            $table->tinyInteger('EmployeeIdConfig')->nullable();
            $table->tinyInteger('LocationIdConfig')->nullable();
            $table->tinyInteger('DbNotificationDays')->nullable();
            $table->unsignedInteger('TimeZoneId')->nullable()->default(1)->index('timezone_id');
            $table->tinyInteger('HardwareProductLifeYears')->default(4);
            $table->enum('ClientStatus', ['Active', 'Inactive', 'Cancelled', 'Suspended', 'Deleted'])->nullable()->default('Active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Client');
    }
};
