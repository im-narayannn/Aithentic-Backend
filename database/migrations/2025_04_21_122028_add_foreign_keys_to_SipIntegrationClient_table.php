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
        Schema::table('SipIntegrationClient', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'FK1_SipIntegrationClient')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('cascade');
            $table->foreign(['BrandProductId'], 'FK2_SipIntegrationClient')->references(['BrandProductId'])->on('BrandProductMaster')->onUpdate('restrict')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('SipIntegrationClient', function (Blueprint $table) {
            $table->dropForeign('FK1_SipIntegrationClient');
            $table->dropForeign('FK2_SipIntegrationClient');
        });
    }
};
