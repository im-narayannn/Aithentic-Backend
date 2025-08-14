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
        Schema::table('InvoiceLog', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'fk_client_ilog')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['InvoiceId'], 'fk_invoice_ilog')->references(['InvoiceId'])->on('Invoice')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['SubscriptionId'], 'fk_subscription_ilog')->references(['SubscriptionId'])->on('Subscription')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('InvoiceLog', function (Blueprint $table) {
            $table->dropForeign('fk_client_ilog');
            $table->dropForeign('fk_invoice_ilog');
            $table->dropForeign('fk_subscription_ilog');
        });
    }
};
