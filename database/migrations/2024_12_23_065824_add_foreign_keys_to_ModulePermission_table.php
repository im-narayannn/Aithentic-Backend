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
        Schema::table('ModulePermission', function (Blueprint $table) {
            $table->foreign(['ModuleId'], 'ModulePermission_Module')->references(['ModuleId'])->on('Module')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ModulePermission', function (Blueprint $table) {
            $table->dropForeign('ModulePermission_Module');
        });
    }
};
