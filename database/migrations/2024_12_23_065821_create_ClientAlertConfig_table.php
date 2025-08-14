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
        Schema::create('ClientAlertConfig', function (Blueprint $table) {
            $table->increments('ClientAlertConfigId');
            $table->unsignedInteger('ClientId')->index('clientalertconfig_client');
            $table->unsignedSmallInteger('DaysContractEnd')->nullable();
            $table->unsignedSmallInteger('DaysAlertAuditInterval')->nullable();
            $table->unsignedSmallInteger('DaysAlertAuditWarning')->nullable();
            $table->unsignedSmallInteger('DaysChangeNotification')->nullable();
            $table->unsignedTinyInteger('EmailAlert')->nullable();
            $table->string('EmailBusiness', 100)->nullable();
            $table->unsignedTinyInteger('EmailPingAlert')->nullable();
            $table->date('AuditDate')->nullable();
            $table->enum('AssetLimitNotification', ['25', '50', '75', '95'])->nullable()->default('75');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ClientAlertConfig');
    }
};
