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
        Schema::table('PlanSlot', function (Blueprint $table) {
            $table->foreign(['PlanId'], 'PlanSlot_fk0')->references(['PlanId'])->on('Plan')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('PlanSlot', function (Blueprint $table) {
            $table->dropForeign('PlanSlot_fk0');
        });
    }
};
