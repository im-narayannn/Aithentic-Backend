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
        Schema::create('SipConnectorSettings', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('sipIntegrationClientId')->nullable()->index('fk_sipintegrationclient');
            $table->string('settingKey', 50);
            $table->string('settingValue', 100)->nullable();
            $table->timestamp('createdAt')->nullable()->useCurrent();
            $table->string('createdBy', 50)->nullable();
            $table->timestamp('updatedAt')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->string('updatedBy', 50)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('SipConnectorSettings');
    }
};
