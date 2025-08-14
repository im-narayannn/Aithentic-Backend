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
        Schema::create('CompanyDomain', function (Blueprint $table) {
            $table->increments('CompanyDomainId');
            $table->unsignedInteger('CompanyId')->index('companydomain_company');
            $table->string('CompanyDomainName', 100)->unique('companydomainname');
            $table->unsignedInteger('ClientIdAddedBy')->index('companydomain_client');
            $table->enum('CompanyDomainStatus', ['Active', 'Inactive', 'Deleted'])->default('Active')->comment('1-Inactive,2-Active,3-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('CompanyDomain');
    }
};
