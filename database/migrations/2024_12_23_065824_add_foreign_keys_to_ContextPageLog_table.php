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
        Schema::table('ContextPageLog', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ContextPageLog_ibfk_2')
                ->references(['ClientId'])
                ->on('Client')
                ->onUpdate('restrict')
                ->onDelete('restrict');

            $table->foreign(['CreatedBy'], 'ContextPageLog_ibfk_3')
                ->references(['UserId'])
                ->on('User')
                ->onUpdate('restrict')
                ->onDelete('restrict');

            $table->foreign(['UpdatedBy'], 'ContextPageLog_ibfk_4')
                ->references(['UserId'])
                ->on('User')
                ->onUpdate('restrict')
                ->onDelete('restrict');

            $table->foreign(['ClientRoleId'], 'FK_ContextPageLog_ClientRoleId')
                ->references(['ClientRoleId'])
                ->on('ClientRole')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['PageSectionLinkId'], 'FK_ContextPageLog_PageSectionLinkId')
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
        Schema::table('ContextPageLog', function (Blueprint $table) {
            $table->dropForeign('ContextPageLog_ibfk_2');
            $table->dropForeign('ContextPageLog_ibfk_3');
            $table->dropForeign('ContextPageLog_ibfk_4');
            $table->dropForeign('FK_ContextPageLog_ClientRoleId');
            $table->dropForeign('FK_ContextPageLog_PageSectionLinkId');
        });
    }
};
