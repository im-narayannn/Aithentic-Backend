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
        Schema::table('ItemTechHierarchy', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ItemTechHierarchy_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ItemTechChildId'], 'ItemTechHierarchy_fk1')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ItemTechParentId'], 'ItemTechHierarchy_fk2')->references(['ItemTechId'])->on('ItemTech')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ItemTechHierarchy', function (Blueprint $table) {
            $table->dropForeign('ItemTechHierarchy_fk0');
            $table->dropForeign('ItemTechHierarchy_fk1');
            $table->dropForeign('ItemTechHierarchy_fk2');
        });
    }
};
