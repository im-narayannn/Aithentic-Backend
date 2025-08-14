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
        Schema::table('DepartmentHierarchy', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'FK_DepartmentHierarchy_Client')
                ->references(['ClientId'])
                ->on('Client')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['CreatedBy'], 'FK_DepartmentHierarchy_CreatedBy')
                ->references(['UserId'])
                ->on('User')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['DepartmentChildId'], 'FK_DepartmentHierarchy_DepartmentChild')
                ->references(['DepartmentId'])
                ->on('Department')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['DepartmentParentId'], 'FK_DepartmentHierarchy_DepartmentParent')
                ->references(['DepartmentId'])
                ->on('Department')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['UpdatedBy'], 'FK_DepartmentHierarchy_UpdatedBy')
                ->references(['UserId'])
                ->on('User')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('DepartmentHierarchy', function (Blueprint $table) {
            $table->dropForeign('FK_DepartmentHierarchy_Client');
            $table->dropForeign('FK_DepartmentHierarchy_CreatedBy');
            $table->dropForeign('FK_DepartmentHierarchy_DepartmentChild');
            $table->dropForeign('FK_DepartmentHierarchy_DepartmentParent');
            $table->dropForeign('FK_DepartmentHierarchy_UpdatedBy');
        });
    }
};
