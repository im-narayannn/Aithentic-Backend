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
        Schema::table('ClientDefaultBehaviour', function (Blueprint $table) {
            $table->foreign(['ClientId'], 'ClientDefaultBehaviour_ibfk_1')
                ->references(['ClientId'])
                ->on('Client')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['ItemAssignedId'], 'ClientDefaultBehaviour_ibfk_2')
                ->references(['ItemAssignedId'])
                ->on('ItemAssigned')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['AddressBookId'], 'ClientDefaultBehaviour_ibfk_3')
                ->references(['AddressBookId'])
                ->on('AddressBook')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);

            $table->foreign(['DepartmentId'], 'ClientDefaultBehaviour_ibfk_4')
                ->references(['DepartmentId'])
                ->on('Department')
                ->onUpdate(NO_ACTION)
                ->onDelete(NO_ACTION);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ClientDefaultBehaviour', function (Blueprint $table) {
            $table->dropForeign('ClientDefaultBehaviour_ibfk_1');
            $table->dropForeign('ClientDefaultBehaviour_ibfk_2');
            $table->dropForeign('ClientDefaultBehaviour_ibfk_3');
            $table->dropForeign('ClientDefaultBehaviour_ibfk_4');
        });
    }
};
