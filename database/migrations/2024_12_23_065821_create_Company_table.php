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
        Schema::create('Company', function (Blueprint $table) {
            $table->increments('CompanyId');
            $table->string('CompanyName', 100)->unique('companyname');
            $table->unsignedInteger('ClientId')->nullable();
            $table->enum('CompanyStatus', ['Active', 'Inactive', 'Invited', 'Cancelled', 'Deleted'])->default('Inactive')->index('companystatus')->comment('1-Active,2-Inactive,3-Invited,4-Cancelled,5-Deleted');
            $table->timestamp('CreatedAt')->useCurrent();
            $table->timestamp('UpdatedAt')->useCurrentOnUpdate()->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('Company');
    }
};
