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
        Schema::table('Plan', function (Blueprint $table) {
            $table->foreign(['PlanTypeId'], 'Plan_fk0')->references(['PlanTypeId'])->on('PlanType')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientRoleId'], 'PlanClientRole_fk0')->references(['ClientRoleId'])->on('ClientRole')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('Plan', function (Blueprint $table) {
            $table->dropForeign('Plan_fk0');
            $table->dropForeign('PlanClientRole_fk0');
        });
    }
};
