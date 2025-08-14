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
        Schema::table('SuggestedArticle', function (Blueprint $table) {
            $table->foreign(['ClientRoleId'], 'SuggestedArticleClientRole_fk0')->references(['ClientRoleId'])->on('ClientRole')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('SuggestedArticle', function (Blueprint $table) {
            $table->dropForeign('SuggestedArticleClientRole_fk0');
        });
    }
};
