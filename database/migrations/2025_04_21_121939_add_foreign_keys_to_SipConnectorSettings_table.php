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
        Schema::table('SipConnectorSettings', function (Blueprint $table) {
            $table->foreign(['sipIntegrationClientId'], 'fk_sipIntegrationClient')->references(['IntegrationClientId'])->on('SipIntegrationClient')->onUpdate('no action')->onDelete('no action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('SipConnectorSettings', function (Blueprint $table) {
            $table->dropForeign('fk_sipIntegrationClient');
        });
    }
};
