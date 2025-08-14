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
        Schema::table('TechCostPaymentHistory', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'TechCostPaymentHistory_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechCostId'], 'TechCostPaymentHistory_fk1')->references(['TechCostId'])->on('TechCost')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('TechCostPaymentHistory', function (Blueprint $table) {
            $table->dropForeign('TechCostPaymentHistory_fk0');
            $table->dropForeign('TechCostPaymentHistory_fk1');
        });
    }
};
