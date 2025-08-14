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
        Schema::table('ItemTech', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ItemTech_fk0')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['BrandProductId'], 'ItemTech_fk1')->references(['BrandProductId'])->on('BrandProductMaster')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['BrandId'], 'ItemTech_fk2')->references(['BrandId'])->on('Brand')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechTypesId'], 'ItemTech_fk3')->references(['TechTypesId'])->on('TechTypes')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechGroupId'], 'ItemTech_fk4')->references(['TechGroupId'])->on('TechGroup')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['LifeCycleStatusId'], 'ItemTech_fk5')->references(['LifeCycleStatusId'])->on('LifeCycleStatus')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['AddressBookId'], 'ItemTech_fk6')->references(['AddressBookId'])->on('AddressBook')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['DepartmentId'], 'ItemTech_fk7')->references(['DepartmentId'])->on('Department')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['ItemAssignedId'], 'ItemTech_fk8')->references(['ItemAssignedId'])->on('ItemAssigned')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ItemTech', function (Blueprint $table) {
            $table->dropForeign('ItemTech_fk0');
            $table->dropForeign('ItemTech_fk1');
            $table->dropForeign('ItemTech_fk2');
            $table->dropForeign('ItemTech_fk3');
            $table->dropForeign('ItemTech_fk4');
            $table->dropForeign('ItemTech_fk5');
            $table->dropForeign('ItemTech_fk6');
            $table->dropForeign('ItemTech_fk7');
            $table->dropForeign('ItemTech_fk8');
        });
    }
};
