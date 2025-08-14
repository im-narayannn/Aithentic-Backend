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
        Schema::table('PaymentPeriod', function (Blueprint $table) {
            $table->foreign(['LanguageId'], 'PaymentPeriod_fk0')->references(['LanguageId'])->on('Language')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'PaymentPeriod_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('PaymentPeriod', function (Blueprint $table) {
            $table->dropForeign('PaymentPeriod_fk0');
            $table->dropForeign('PaymentPeriod_fk1');
        });
    }
};
