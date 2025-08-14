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
        Schema::table('UserMetadata', function (Blueprint $table) {
            $table->foreign(['UserId'], 'UserMetadata_fk0')->references(['UserId'])->on('User')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('UserMetadata', function (Blueprint $table) {
            $table->dropForeign('UserMetadata_fk0');
        });
    }
};
