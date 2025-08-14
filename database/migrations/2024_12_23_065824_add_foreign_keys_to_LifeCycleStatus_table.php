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
        Schema::table('LifeCycleStatus', function (Blueprint $table) {
            $table->foreign(['TechTypesId'], 'LifeCycleMetadata_fk0')->references(['TechTypesId'])->on('TechTypes')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientID'], 'LifeCycleMetadata_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('LifeCycleStatus', function (Blueprint $table) {
            $table->dropForeign('LifeCycleMetadata_fk0');
            $table->dropForeign('LifeCycleMetadata_fk1');
        });
    }
};
