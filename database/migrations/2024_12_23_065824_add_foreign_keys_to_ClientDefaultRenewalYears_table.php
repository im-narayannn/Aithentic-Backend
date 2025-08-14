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
        Schema::table('ClientDefaultRenewalYears', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'FK_Client_ClientDefaultRenewalYears')->references(['ClientId'])->on('Client')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CreatedBy'], 'FK_CreatedBy_ClientDefaultRenewalYears')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechGroupId'], 'FK_TechGroup_ClientDefaultRenewalYears')->references(['TechGroupId'])->on('TechGroup')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['TechTypesId'], 'FK_TechTypes_ClientDefaultRenewalYears')->references(['TechTypesId'])->on('TechTypes')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['UpdatedBy'], 'FK_UpdatedBy_ClientDefaultRenewalYears')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientDefaultRenewalYears', function (Blueprint $table) {
            $table->dropForeign('FK_Client_ClientDefaultRenewalYears');
            $table->dropForeign('FK_CreatedBy_ClientDefaultRenewalYears');
            $table->dropForeign('FK_TechGroup_ClientDefaultRenewalYears');
            $table->dropForeign('FK_TechTypes_ClientDefaultRenewalYears');
            $table->dropForeign('FK_UpdatedBy_ClientDefaultRenewalYears');
        });
    }
};
