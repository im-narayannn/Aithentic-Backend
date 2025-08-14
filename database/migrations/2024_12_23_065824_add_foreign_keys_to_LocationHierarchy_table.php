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
        Schema::table('LocationHierarchy', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'FK_LocationHierarchy_Client')
                ->references(['ClientId'])
                ->on('Client')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['CreatedBy'], 'FK_LocationHierarchy_CreatedBy')
                ->references(['UserId'])
                ->on('User')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['AddressBookChildId'], 'FK_LocationHierarchy_LocationChild')
                ->references(['AddressBookId'])
                ->on('AddressBook')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['AddressBookParentId'], 'FK_LocationHierarchy_LocationParent')
                ->references(['AddressBookId'])
                ->on('AddressBook')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['UpdatedBy'], 'FK_LocationHierarchy_UpdatedBy')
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
        Schema::table('LocationHierarchy', function (Blueprint $table) {
            $table->dropForeign('FK_LocationHierarchy_Client');
            $table->dropForeign('FK_LocationHierarchy_CreatedBy');
            $table->dropForeign('FK_LocationHierarchy_LocationChild');
            $table->dropForeign('FK_LocationHierarchy_LocationParent');
            $table->dropForeign('FK_LocationHierarchy_UpdatedBy');
        });
    }
};
