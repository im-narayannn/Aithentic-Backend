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
        Schema::table('Invoice', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'fk_client')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['SubscriptionId'], 'fk_subscription')->references(['SubscriptionId'])->on('Subscription')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('Invoice', function (Blueprint $table) {
            $table->dropForeign('fk_client');
            $table->dropForeign('fk_subscription');
        });
    }
};
