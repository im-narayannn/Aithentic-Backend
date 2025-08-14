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
        Schema::create('TechGroup', function (Blueprint $table) {
            $table->increments('TechGroupId');
            $table->unsignedInteger('ClientId')->default(0)->index('techgroup_fk0');
            $table->string('GroupName', 500)->nullable()->index('groupname');
            $table->string('GroupDescription', 250)->default('');
            $table->unsignedInteger('LanguageId')->default(1)->index('techgroup_language');
            $table->enum('TechGroupStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
            $table->date('ExpireDt')->default('9999-01-01');

            $table->unique(['GroupName'], 'groupname_2');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('TechGroup');
    }
};
