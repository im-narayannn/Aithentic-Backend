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
        Schema::create('Alert', function (Blueprint $table) {
            $table->increments('AlertId');
            $table->unsignedInteger('ClientId')->index('alert_client');
            $table->unsignedInteger('UserId');
            $table->unsignedInteger('AlertSourceTypeId')->index('alert_alertsourcetype');
            $table->enum('AlertType', ['System', 'Response', 'Change'])->comment('1-System,2-Response,3-Change');
            $table->unsignedInteger('EntityId');
            $table->tinyInteger('IsRead')->default(0);
            $table->text('Content')->nullable();
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->index(['UserId', 'CreatedAt'], 'k_userid_createdat');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Alert');
    }
};
