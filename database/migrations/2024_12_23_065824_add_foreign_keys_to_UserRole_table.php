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
        Schema::table('UserRole', function (Blueprint $table) {
            $table->foreign(['ClientRoleId'], 'fk_clientid')->references(['ClientRoleId'])->on('ClientRole')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['CreatedBy'], 'fk_created_by_user')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['UpdatedBy'], 'fk_updated_by_user')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('UserRole', function (Blueprint $table) {
            $table->dropForeign('fk_clientid');
            $table->dropForeign('fk_created_by_user');
            $table->dropForeign('fk_updated_by_user');
        });
    }
};
