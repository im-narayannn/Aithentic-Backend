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
        Schema::table('BrandProductMaster', function (Blueprint $table) {
            $table->foreign(['BrandId'], 'BrandProductMaster_fk0')->references(['BrandId'])->on('Brand')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ClientId'], 'BrandProductMaster_fk1')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechGroupId'], 'BrandProductMaster_fk2')->references(['TechGroupId'])->on('TechGroup')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('BrandProductMaster', function (Blueprint $table) {
            $table->dropForeign('BrandProductMaster_fk0');
            $table->dropForeign('BrandProductMaster_fk1');
            $table->dropForeign('BrandProductMaster_fk2');
        });
    }
};
