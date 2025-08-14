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
        Schema::table('ContextPage', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ClientId_FK')
                ->references(['ClientId'])
                ->on('Client')
                ->onUpdate('restrict')
                ->onDelete('restrict');

            $table->foreign(['ClientRoleId'], 'FK_ContextPage_ClientRoleId')
                ->references(['ClientRoleId'])
                ->on('ClientRole')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['PageSectionLinkId'], 'FK_ContextPage_PageSectionLinkId')
                ->references(['PageSectionLinkId'])
                ->on('PageSectionLink')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ContextPage', function (Blueprint $table) {
            $table->dropForeign('ClientId_FK');
            $table->dropForeign('FK_ContextPage_ClientRoleId');
            $table->dropForeign('FK_ContextPage_PageSectionLinkId');
        });
    }
};
