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
        Schema::create('CompanyContact', function (Blueprint $table) {
            $table->increments('CompanyContactId');
            $table->unsignedInteger('CompanyId');
            $table->string('ContactName', 45)->nullable();
            $table->string('ContactEmail', 45)->nullable();
            $table->string('CountryIso')->nullable();
            $table->string('ContactPhone', 11)->nullable();
            $table->unsignedInteger('ClientIdAddedBy');
            $table->enum('Status', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['CompanyId', 'ContactEmail'], 'CompanyContact_companyid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CompanyContact');
    }
};
