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
        Schema::table('SuspendSubscriptionRequest', function (Blueprint $table) {
            $table->foreign(['SubscriptionId'], 'SuspendSubscriptionRequest_fk1')->references(['SubscriptionId'])->on('Subscription')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('SuspendSubscriptionRequest', function (Blueprint $table) {
            $table->dropForeign('SuspendSubscriptionRequest_fk1');
        });
    }
};
