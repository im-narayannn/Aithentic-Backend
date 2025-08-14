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
        Schema::create('SuggestedArticle', function (Blueprint $table) {
            $table->increments('SuggestedArticleId');
            $table->text('Question')->nullable();
            $table->text('Answer')->nullable();
            $table->text('AnswerText')->nullable();
            $table->tinyInteger('DisplayOrder')->nullable();
            $table->enum('SuggestedArticleStatus', ['All', 'Active', 'Inactive'])->default('Inactive')->comment('1-All,2-Active,3-Inactive');
            $table->boolean('FeaturedArticle')->nullable()->default(false)->comment('0=>Not Featured, 1=>Featured');
            $table->date('StartDate')->nullable();
            $table->date('EndDate')->nullable();
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
            $table->timestamp('DeletedAt')->nullable();
            $table->unsignedInteger('ClientRoleId')->nullable()->index('suggestedarticleclientrole_fk0');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('SuggestedArticle');
    }
};
